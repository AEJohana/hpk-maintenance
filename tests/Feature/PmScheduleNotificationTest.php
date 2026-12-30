<?php

namespace Tests\Feature;

use App\Models\AccessRole;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Location;
use App\Models\Machine;
use App\Models\PmForm;
use App\Models\PmReport;
use App\Models\PmSchedule;
use App\Models\ReminderSetting;
use App\Models\User;
use App\Models\UserModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PmScheduleNotificationTest extends TestCase
{
    use RefreshDatabase;

    private int $branchId;

    private Department $dept;

    private Location $loc;

    private User $tech;

    private User $examiner;

    private User $approver;

    private User $templateMgr;

    private User $dailyOperator;

    private User $admin;

    private PmForm $form;

    /** @var array<int, Machine> */
    private array $machines = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['pm.soffice_path' => '']);

        $this->branchId = Branch::first()->id;
        $this->dept = Department::create(['name' => 'Maintenance', 'branch_id' => $this->branchId]);
        $this->loc = Location::create(['name' => 'Line 1 Welding', 'area' => 'Pabrik', 'branch_id' => $this->branchId, 'active' => true]);

        $this->tech = $this->makeUser('pms_tech', ['pm_input']);
        $this->examiner = $this->makeUser('pms_examiner', ['pm_examine']);
        $this->approver = $this->makeUser('pms_approver', ['pm_approve']);
        $this->templateMgr = $this->makeUser('pms_tplmgr', ['pm_templates']);
        $this->dailyOperator = $this->makeUser('pms_daily_op', ['daily'], false, $this->loc->id);
        $this->admin = $this->makeUser('pms_admin', [], true);

        $this->form = PmForm::create([
            'branch_id' => $this->branchId,
            'code' => 'PM-GMAW-TEST',
            'name' => 'Maintenance - GMAW Test',
            'supported_periods' => ['1_bulan', '3_bulan', '6_bulan', '1_tahun'],
            'schema' => [
                ['label' => 'Cek Kabel Las', 'type' => 'condition', 'required' => true, 'period_scopes' => []],
            ],
            'active' => true,
        ]);

        for ($i = 1; $i <= 4; $i++) {
            $m = Machine::create([
                'branch_id' => $this->branchId,
                'code' => sprintf('GMAW-%03d', $i),
                'name' => 'GMAW',
                'brand' => 'Panasonic',
                'qr_value' => sprintf('GMAW / GMAW-%03d / PRD Maintenance - GMAW', $i),
                'department_id' => $this->dept->id,
                'location_id' => $this->loc->id,
                'active' => true,
            ]);
            $this->form->machines()->attach($m->id, ['active' => true]);
            $this->machines[$i] = $m;
        }
    }

    private function makeUser(string $username, array $modules, bool $isAdmin = false, ?int $locationId = null): User
    {
        $roleType = $isAdmin ? 'admin' : 'maintenance';
        $user = User::create([
            'name' => strtoupper($username),
            'username' => $username,
            'email' => "{$username}@example.test",
            'password' => Hash::make('password1234'),
            'is_admin' => $isAdmin,
            'role' => $roleType,
            'active' => true,
            'role_id' => AccessRole::where('type', $roleType)->first()->id,
            'branch_id' => $isAdmin ? null : $this->branchId,
            'department_id' => $this->dept->id,
            'location_id' => $locationId,
        ]);

        foreach ($modules as $mod) {
            DB::table((new UserModule)->getTable())->insert(['user_id' => $user->id, 'module' => $mod]);
        }

        return $user;
    }

    private function sampleSignatureDataUrl(): string
    {
        $img = imagecreatetruecolor(120, 40);
        $white = imagecolorallocate($img, 255, 255, 255);
        $navy = imagecolorallocate($img, 15, 37, 68);
        imagefill($img, 0, 0, $white);
        imageline($img, 10, 20, 110, 25, $navy);
        ob_start();
        imagepng($img);
        $png = ob_get_clean();
        imagedestroy($img);

        return 'data:image/png;base64,'.base64_encode($png);
    }

    public function test_pm_schedule_and_reminder_tables_follow_prefix_conventions(): void
    {
        $this->assertTrue(Schema::hasTable('trnks_pm_schedules'));
        $this->assertTrue(Schema::hasColumns('trnks_pm_schedules', [
            'branch_id', 'machine_id', 'pm_form_id', 'period',
            'next_due_date', 'previous_due_date', 'last_completed_date', 'last_report_id', 'active',
        ]));

        $this->assertTrue(Schema::hasTable('mstrs_reminder_settings'));
        $this->assertTrue(Schema::hasColumns('mstrs_reminder_settings', [
            'pm_enabled', 'pm_lead_days', 'pm_repeat_minutes', 'pm_sound_enabled', 'pm_notify_approval',
        ]));
    }

    public function test_floating_schedule_advances_on_submit_and_reverts_on_reject(): void
    {
        // Uji kalkulasi no-overflow (31 Jan + 1 Bulan -> 28 Feb)
        $this->assertSame(
            '2026-02-28',
            PmSchedule::addPeriodToDate(Carbon::parse('2026-01-31'), '1_bulan')->toDateString()
        );

        try {
            Carbon::setTestNow(Carbon::create(2026, 1, 12, 9, 0, 0, 'Asia/Jakarta'));

            $machine = $this->machines[1];
            $schedule = PmSchedule::create([
                'branch_id' => $this->branchId,
                'machine_id' => $machine->id,
                'pm_form_id' => $this->form->id,
                'period' => '3_bulan',
                'next_due_date' => '2026-01-10',
                'active' => true,
            ]);

            // Teknisi scan QR, membuat laporan & klik Submit pada 2026-01-12
            $this->actingAs($this->tech)
                ->post(route('pm.scan.resolve'), ['code' => $machine->qr_value, 'lookup' => 'qr'])
                ->assertRedirect(route('pm.scan'));

            $createRes = $this->actingAs($this->tech)
                ->post(route('pm.store'), [
                    'machine_id' => $machine->id,
                    'pm_form_id' => $this->form->id,
                    'period' => '3_bulan',
                ]);
            $createRes->assertRedirect();
            $report = PmReport::latest('id')->firstOrFail();

            $fieldKey = $this->form->normalizedSchema()[0]['key'];
            $this->actingAs($this->tech)
                ->post(route('pm.save', $report), [
                    'action' => 'submit',
                    'answers' => [$fieldKey => ['value' => 'OK', 'note' => '']],
                ])
                ->assertRedirect(route('pm.show', $report));

            $schedule->refresh();
            $this->assertSame('2026-01-10', $schedule->previous_due_date->toDateString());
            $this->assertSame('2026-04-12', $schedule->next_due_date->toDateString());
            $this->assertSame('2026-01-12', $schedule->last_completed_date->toDateString());
            $this->assertSame($report->id, $schedule->last_report_id);

            // Tahap 1 Reject -> jadwal otomatis kembali ke 2026-01-10
            $this->actingAs($this->examiner)
                ->post(route('pm.examine', $report), [
                    'decision' => 'reject',
                    'note' => 'Foto belum jelas, silakan ulangi pemeriksaan.',
                ])
                ->assertRedirect(route('pm.show', $report));

            $schedule->refresh();
            $this->assertSame('2026-01-10', $schedule->next_due_date->toDateString());
            $this->assertNull($schedule->previous_due_date);

            // Laporan ditolak berhenti permanen; teknisi scan QR & buat laporan baru pada 2026-01-14
            Carbon::setTestNow(Carbon::create(2026, 1, 14, 10, 0, 0, 'Asia/Jakarta'));

            $this->actingAs($this->tech)
                ->post(route('pm.scan.resolve'), ['code' => $machine->qr_value, 'lookup' => 'qr'])
                ->assertRedirect(route('pm.scan'));

            $this->actingAs($this->tech)
                ->post(route('pm.store'), [
                    'machine_id' => $machine->id,
                    'pm_form_id' => $this->form->id,
                    'period' => '3_bulan',
                ])
                ->assertRedirect();
            $reportRe = PmReport::latest('id')->firstOrFail();

            $this->actingAs($this->tech)
                ->post(route('pm.save', $reportRe), [
                    'action' => 'submit',
                    'answers' => [$fieldKey => ['value' => 'OK', 'note' => '']],
                ])
                ->assertRedirect(route('pm.show', $reportRe));

            $schedule->refresh();
            $this->assertSame('2026-01-10', $schedule->previous_due_date->toDateString());
            $this->assertSame('2026-04-14', $schedule->next_due_date->toDateString());

            // Tahap 1 Pass -> jadwal tetap 2026-04-14
            $this->actingAs($this->examiner)
                ->post(route('pm.examine', $reportRe), [
                    'decision' => 'pass',
                    'note' => 'Lengkap.',
                    'signature' => $this->sampleSignatureDataUrl(),
                ])
                ->assertRedirect(route('pm.show', $reportRe));

            $schedule->refresh();
            $this->assertSame('2026-04-14', $schedule->next_due_date->toDateString());

            // Tahap 2 Reject -> jadwal otomatis kembali ke 2026-01-10
            $this->actingAs($this->approver)
                ->post(route('pm.approve', $reportRe), [
                    'decision' => 'reject',
                    'note' => 'Cek ulang koneksi grounding.',
                ])
                ->assertRedirect(route('pm.show', $reportRe));

            $schedule->refresh();
            $this->assertSame('2026-01-10', $schedule->next_due_date->toDateString());
            $this->assertNull($schedule->previous_due_date);

            // Mesin tanpa jadwal yang disubmit pada 31 Jan otomatis dibuatkan jadwal baru 28 Feb (no-overflow)
            Carbon::setTestNow(Carbon::create(2026, 1, 31, 11, 0, 0, 'Asia/Jakarta'));

            $unscheduledMachine = $this->machines[2];
            $this->actingAs($this->tech)
                ->post(route('pm.scan.resolve'), ['code' => $unscheduledMachine->qr_value, 'lookup' => 'qr'])
                ->assertRedirect(route('pm.scan'));

            $this->actingAs($this->tech)
                ->post(route('pm.store'), [
                    'machine_id' => $unscheduledMachine->id,
                    'pm_form_id' => $this->form->id,
                    'period' => '1_bulan',
                ])
                ->assertRedirect();
            $report2 = PmReport::latest('id')->firstOrFail();

            $this->actingAs($this->tech)
                ->post(route('pm.save', $report2), [
                    'action' => 'submit',
                    'answers' => [$fieldKey => ['value' => 'OK', 'note' => '']],
                ])
                ->assertRedirect(route('pm.show', $report2));

            $autoCreated = PmSchedule::where('machine_id', $unscheduledMachine->id)
                ->where('pm_form_id', $this->form->id)
                ->where('period', '1_bulan')
                ->first();
            $this->assertNotNull($autoCreated);
            $this->assertSame('2026-02-28', $autoCreated->next_due_date->toDateString());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_four_week_grouping_bulk_distribute_and_auto_generate(): void
    {
        $this->assertSame(1, PmSchedule::weekOfMonth(Carbon::parse('2026-05-01')));
        $this->assertSame(1, PmSchedule::weekOfMonth(Carbon::parse('2026-05-07')));
        $this->assertSame(2, PmSchedule::weekOfMonth(Carbon::parse('2026-05-08')));
        $this->assertSame(2, PmSchedule::weekOfMonth(Carbon::parse('2026-05-14')));
        $this->assertSame(3, PmSchedule::weekOfMonth(Carbon::parse('2026-05-15')));
        $this->assertSame(3, PmSchedule::weekOfMonth(Carbon::parse('2026-05-21')));
        $this->assertSame(4, PmSchedule::weekOfMonth(Carbon::parse('2026-05-22')));
        $this->assertSame(4, PmSchedule::weekOfMonth(Carbon::parse('2026-05-31')));

        // Bulk distribute 4 mesin pada 1 bulan ke Minggu 1-4
        $this->actingAs($this->templateMgr)
            ->post(route('pm.schedules.bulk'), [
                'pm_form_id' => $this->form->id,
                'period' => '3_bulan',
                'mode' => 'distribute_4_weeks',
                'month' => '2026-05',
            ])
            ->assertRedirect();

        $dates = PmSchedule::where('pm_form_id', $this->form->id)
            ->where('period', '3_bulan')
            ->orderBy('next_due_date')
            ->pluck('next_due_date')
            ->map(fn ($d) => $d->toDateString())
            ->all();

        $this->assertSame(['2026-05-01', '2026-05-08', '2026-05-15', '2026-05-22'], $dates);

        // Halaman Jadwal PM menampilkan ke-4 minggu & 4 mesin tanpa em dash
        $this->actingAs($this->tech)
            ->get(route('pm.schedules.index', ['month' => '2026-05']))
            ->assertOk()
            ->assertSee('Minggu 1')
            ->assertSee('Minggu 2')
            ->assertSee('Minggu 3')
            ->assertSee('Minggu 4')
            ->assertSee('GMAW-001')
            ->assertSee('GMAW-004')
            ->assertDontSee('—');

        // Auto-generate melengkapi periode tersisa tanpa menimpa 3_bulan yang sudah ada
        $this->actingAs($this->admin)
            ->post(route('pm.schedules.auto-generate'), [
                'month' => '2026-05',
                'spread_across_period' => '1',
            ])
            ->assertRedirect();

        // 4 mesin x 4 periode = 16 jadwal total
        $this->assertSame(16, PmSchedule::where('pm_form_id', $this->form->id)->count());
        // Jadwal 3_bulan tidak berubah
        $this->assertSame(
            '2026-05-01',
            PmSchedule::where('machine_id', $this->machines[1]->id)->where('period', '3_bulan')->value('next_due_date')->toDateString()
        );
    }

    public function test_schedule_management_is_restricted_to_authorized_roles(): void
    {
        $schedule = PmSchedule::create([
            'branch_id' => $this->branchId,
            'machine_id' => $this->machines[1]->id,
            'pm_form_id' => $this->form->id,
            'period' => '3_bulan',
            'next_due_date' => '2026-05-01',
            'active' => true,
        ]);

        // Operator produksi tanpa pm.view tidak bisa membuka jadwal PM
        $this->actingAs($this->dailyOperator)
            ->get(route('pm.schedules.index'))
            ->assertForbidden();

        // Teknisi (pm_input) dan Pemeriksa (pm_examine) hanya read-only
        foreach ([$this->tech, $this->examiner] as $readOnlyUser) {
            $this->actingAs($readOnlyUser)
                ->get(route('pm.schedules.index'))
                ->assertOk()
                ->assertDontSee('Atur Jadwal Massal');

            $this->actingAs($readOnlyUser)
                ->post(route('pm.schedules.store'), [
                    'machine_id' => $this->machines[2]->id,
                    'pm_form_id' => $this->form->id,
                    'period' => '3_bulan',
                    'next_due_date' => '2026-05-10',
                ])
                ->assertForbidden();

            $this->actingAs($readOnlyUser)
                ->post(route('pm.schedules.update', $schedule), ['next_due_date' => '2026-05-12'])
                ->assertForbidden();

            $this->actingAs($readOnlyUser)
                ->post(route('pm.schedules.toggle-active', $schedule))
                ->assertForbidden();

            $this->actingAs($readOnlyUser)
                ->post(route('pm.schedules.bulk'), [
                    'pm_form_id' => $this->form->id,
                    'period' => '3_bulan',
                    'mode' => 'distribute_4_weeks',
                    'month' => '2026-05',
                ])
                ->assertForbidden();

            $this->actingAs($readOnlyUser)
                ->post(route('pm.schedules.auto-generate'), ['month' => '2026-05'])
                ->assertForbidden();
        }

        // Approver (pm_approve) dan Template Manager (pm_templates) diizinkan mengubah jadwal
        $this->actingAs($this->approver)
            ->post(route('pm.schedules.update', $schedule), [
                'next_due_date' => '2026-05-18',
                'notes' => 'Digeser ke Minggu 3',
            ])
            ->assertRedirect();

        $schedule->refresh();
        $this->assertSame('2026-05-18', $schedule->next_due_date->toDateString());
        $this->assertSame(3, $schedule->weekNumber());
    }

    public function test_role_scoped_pm_notifications_and_daily_operator_isolation(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 5, 10, 9, 0, 0, 'Asia/Jakarta'));

        try {
            // M1: terlambat (7 Mei), M2: hari ini (10 Mei), M3: H-5 (15 Mei), M4: H-15 (25 Mei)
            PmSchedule::create([
                'branch_id' => $this->branchId,
                'machine_id' => $this->machines[1]->id,
                'pm_form_id' => $this->form->id,
                'period' => '3_bulan',
                'next_due_date' => '2026-05-07',
                'active' => true,
            ]);
            PmSchedule::create([
                'branch_id' => $this->branchId,
                'machine_id' => $this->machines[2]->id,
                'pm_form_id' => $this->form->id,
                'period' => '3_bulan',
                'next_due_date' => '2026-05-10',
                'active' => true,
            ]);
            PmSchedule::create([
                'branch_id' => $this->branchId,
                'machine_id' => $this->machines[3]->id,
                'pm_form_id' => $this->form->id,
                'period' => '3_bulan',
                'next_due_date' => '2026-05-15',
                'active' => true,
            ]);
            PmSchedule::create([
                'branch_id' => $this->branchId,
                'machine_id' => $this->machines[4]->id,
                'pm_form_id' => $this->form->id,
                'period' => '3_bulan',
                'next_due_date' => '2026-05-25',
                'active' => true,
            ]);

            // 1 laporan menunggu Pemeriksaan (Tahap 1) + 1 menunggu Persetujuan (Tahap 2)
            PmReport::create([
                'report_code' => 'PM-202605-0001',
                'branch_id' => $this->branchId,
                'machine_id' => $this->machines[1]->id,
                'pm_form_id' => $this->form->id,
                'period' => '1_bulan',
                'inspection_date' => '2026-05-10',
                'status' => PmReport::STATUS_WAITING_EXAMINATION,
                'machine_snapshot' => ['code' => 'GMAW-001', 'name' => 'GMAW'],
                'form_snapshot' => ['name' => $this->form->name, 'fields' => []],
                'answers' => [],
                'created_by' => $this->tech->id,
                'created_by_name' => $this->tech->name,
            ]);
            PmReport::create([
                'report_code' => 'PM-202605-0002',
                'branch_id' => $this->branchId,
                'machine_id' => $this->machines[2]->id,
                'pm_form_id' => $this->form->id,
                'period' => '1_bulan',
                'inspection_date' => '2026-05-10',
                'status' => PmReport::STATUS_WAITING_APPROVAL,
                'machine_snapshot' => ['code' => 'GMAW-002', 'name' => 'GMAW'],
                'form_snapshot' => ['name' => $this->form->name, 'fields' => []],
                'answers' => [],
                'created_by' => $this->tech->id,
                'created_by_name' => $this->tech->name,
            ]);

            // 1) Operator produksi (Daily Check only) tidak eligible & tidak melihat banner PM
            $this->actingAs($this->dailyOperator)
                ->getJson(route('pm.notifications.status'))
                ->assertOk()
                ->assertJson([
                    'eligible' => false,
                    'has_notifications' => false,
                    'badge_count' => 0,
                ]);

            $this->actingAs($this->dailyOperator)
                ->get(route('home'))
                ->assertOk()
                ->assertDontSee('id="js-pm-notification-banner"', false);

            // 2) Teknisi (pm_input): melihat jadwal overdue(1) + today(1) + upcoming H-7(1), tidak melihat approval
            $this->actingAs($this->tech)
                ->getJson(route('pm.notifications.status'))
                ->assertOk()
                ->assertJson([
                    'eligible' => true,
                    'has_notifications' => true,
                    'is_urgent' => true,
                    'badge_count' => 2,
                    'schedule_summary' => [
                        'lead_days' => 7,
                        'overdue_count' => 1,
                        'due_today_count' => 1,
                        'upcoming_count' => 1,
                        'total_alerts' => 3,
                    ],
                    'approval_summary' => [
                        'enabled' => false,
                        'total' => 0,
                    ],
                ]);

            $this->actingAs($this->tech)
                ->get(route('home'))
                ->assertOk()
                ->assertSee('id="js-pm-notification-banner"', false);

            // 3) Pemeriksa (pm_examine): melihat antrean Tahap 1 saja
            $this->actingAs($this->examiner)
                ->getJson(route('pm.notifications.status'))
                ->assertOk()
                ->assertJson([
                    'eligible' => true,
                    'has_notifications' => true,
                    'badge_count' => 1,
                    'schedule_summary' => ['enabled' => false, 'total_alerts' => 0],
                    'approval_summary' => [
                        'waiting_examination' => 1,
                        'waiting_approval' => 0,
                        'total' => 1,
                    ],
                ]);

            // 4) Penyetuju (pm_approve): melihat antrean Tahap 2 saja
            $this->actingAs($this->approver)
                ->getJson(route('pm.notifications.status'))
                ->assertOk()
                ->assertJson([
                    'eligible' => true,
                    'has_notifications' => true,
                    'badge_count' => 1,
                    'schedule_summary' => ['enabled' => false, 'total_alerts' => 0],
                    'approval_summary' => [
                        'waiting_examination' => 0,
                        'waiting_approval' => 1,
                        'total' => 1,
                    ],
                ]);

            // 5) Ubah pm_lead_days ke 3 hari & matikan pm_notify_approval tanpa mengubah setting Daily Reminder
            $this->actingAs($this->admin)
                ->post(route('admin.reminders.pm.update'), [
                    'pm_enabled' => '1',
                    'pm_lead_days' => 3,
                    'pm_repeat_minutes' => 45,
                    'pm_sound_enabled' => '1',
                ])
                ->assertRedirect(route('admin.reminders.edit'));

            $setting = ReminderSetting::forBranch($this->branchId);
            $this->assertSame(3, $setting->pm_lead_days);
            $this->assertSame(45, $setting->pm_repeat_minutes);
            $this->assertFalse($setting->pm_notify_approval);
            $this->assertSame('07:30', $setting->start_time); // Setting harian tetap terjaga
            $this->assertDatabaseHas(ActivityLog::class, ['action' => 'pm_reminder_settings_updated']);

            // M3 (H-5) kini tidak lagi masuk jendela H-3
            $this->actingAs($this->tech)
                ->getJson(route('pm.notifications.status'))
                ->assertOk()
                ->assertJson([
                    'schedule_summary' => [
                        'lead_days' => 3,
                        'overdue_count' => 1,
                        'due_today_count' => 1,
                        'upcoming_count' => 0,
                        'total_alerts' => 2,
                    ],
                ]);

            // Pemeriksa tidak lagi menerima notif approval karena pm_notify_approval dimatikan
            $this->actingAs($this->examiner)
                ->getJson(route('pm.notifications.status'))
                ->assertOk()
                ->assertJson([
                    'has_notifications' => false,
                    'badge_count' => 0,
                ]);
        } finally {
            Carbon::setTestNow();
        }
    }
}
