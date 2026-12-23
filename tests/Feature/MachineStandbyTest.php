<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Checklist;
use App\Models\Department;
use App\Models\Inspection;
use App\Models\Location;
use App\Models\Machine;
use App\Models\MachineStandby;
use App\Models\MaintenanceSchedule;
use App\Models\User;
use App\Models\UserModule;
use App\Services\DailyReminderService;
use App\Services\MonthlyReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MachineStandbyTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Branch $branchB;

    private Department $deptProd;

    private Location $line1;

    private Location $line2;

    private Checklist $checklist;

    private Machine $machine1;

    private User $admin;

    private User $operatorLine1;

    private User $operatorLine2;

    private User $verifier;

    private User $verifierBranchB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::firstOrCreate(['name' => 'Cabang Utama']);
        $this->branchB = Branch::create(['name' => 'Cabang Kedua']);
        $this->deptProd = Department::create(['name' => 'Produksi', 'branch_id' => $this->branch->id, 'active' => true]);
        $this->line1 = Location::create(['name' => 'Line 1 Body 4', 'area' => 'Pabrik', 'branch_id' => $this->branch->id, 'active' => true]);
        $this->line2 = Location::create(['name' => 'Line 2 Subframe 2', 'area' => 'Pabrik', 'branch_id' => $this->branch->id, 'active' => true]);

        $this->checklist = Checklist::create([
            'branch_id' => $this->branch->id,
            'name' => 'PRD Maintenance - GMAW',
            'items' => [['key' => 'nozzle', 'title' => 'Nozzle', 'standard' => 'Tanpa kerak', 'type' => 'condition']],
            'active' => true,
        ]);

        $this->machine1 = Machine::create([
            'branch_id' => $this->branch->id,
            'department_id' => $this->deptProd->id,
            'location_id' => $this->line1->id,
            'code' => 'GMAW-003',
            'name' => 'GMAW',
            'form_name' => $this->checklist->name,
            'qr_value' => 'GMAW / GMAW-003 / PRD Maintenance - GMAW',
            'machine_status' => 'Beroperasi',
            'active' => true,
        ]);

        MaintenanceSchedule::create([
            'machine_id' => $this->machine1->id,
            'checklist_id' => $this->checklist->id,
            'period' => 'daily',
            'starts_on' => '2026-01-01',
            'weekdays' => [1, 2, 3, 4, 5, 6, 7],
            'active' => true,
        ]);

        $this->admin = User::create([
            'name' => 'Administrator',
            'username' => 'admin.sb',
            'email' => 'admin.sb@test.example',
            'password' => Hash::make('password1234'),
            'is_admin' => true,
            'active' => true,
        ]);

        $this->operatorLine1 = User::create([
            'name' => 'Operator Line 1',
            'username' => 'op1.sb',
            'email' => 'op1.sb@test.example',
            'password' => Hash::make('password1234'),
            'branch_id' => $this->branch->id,
            'department_id' => $this->deptProd->id,
            'location_id' => $this->line1->id,
            'active' => true,
        ]);
        UserModule::create(['user_id' => $this->operatorLine1->id, 'module' => 'daily']);

        $this->operatorLine2 = User::create([
            'name' => 'Operator Line 2',
            'username' => 'op2.sb',
            'email' => 'op2.sb@test.example',
            'password' => Hash::make('password1234'),
            'branch_id' => $this->branch->id,
            'department_id' => $this->deptProd->id,
            'location_id' => $this->line2->id,
            'active' => true,
        ]);
        UserModule::create(['user_id' => $this->operatorLine2->id, 'module' => 'daily']);

        $this->verifier = User::create([
            'name' => 'Verifikator MTC',
            'username' => 'verif.sb',
            'email' => 'verif.sb@test.example',
            'password' => Hash::make('password1234'),
            'branch_id' => $this->branch->id,
            'active' => true,
        ]);
        UserModule::create(['user_id' => $this->verifier->id, 'module' => 'verification']);

        $this->verifierBranchB = User::create([
            'name' => 'Verifikator Cabang B',
            'username' => 'verifb.sb',
            'email' => 'verifb.sb@test.example',
            'password' => Hash::make('password1234'),
            'branch_id' => $this->branchB->id,
            'active' => true,
        ]);
        UserModule::create(['user_id' => $this->verifierBranchB->id, 'module' => 'verification']);
    }

    public function test_standby_table_follows_trnks_prefix(): void
    {
        $this->assertTrue(Schema::hasTable('trnks_machine_standbys'));
    }

    public function test_admin_can_directly_set_verified_standby_and_exclude_from_daily_reminder(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 8, 30, 0, 'Asia/Jakarta'));

        try {
            // Before standby: operator gets morning reminder
            $before = app(DailyReminderService::class)->statusFor($this->operatorLine1);
            $this->assertTrue($before['should_remind']);
            $this->assertSame(1, $before['pending_count']);

            // Admin sets standby directly -> immediately verified
            $this->actingAs($this->admin)
                ->post(route('machines.standby.store', $this->machine1), [
                    'reason' => 'Unit cadangan di karantina',
                ])
                ->assertRedirect();

            $standby = MachineStandby::where('machine_id', $this->machine1->id)->firstOrFail();
            $this->assertSame(MachineStandby::STATUS_VERIFIED, $standby->verification_status);
            $this->assertSame($this->admin->id, $standby->verified_by);
            $this->assertSame('Stand by', $this->machine1->fresh()->machine_status);
            $this->assertDatabaseHas(ActivityLog::class, ['action' => 'machine_standby_started']);

            // After standby: operator reminder stops automatically
            $after = app(DailyReminderService::class)->statusFor($this->operatorLine1);
            $this->assertFalse($after['should_remind']);
            $this->assertSame(0, $after['due_total']);
            $this->assertSame(1, $after['standby_count']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_operator_standby_enters_review_queue_and_verifier_can_approve_or_cancel(): void
    {
        // Cross-line operator is forbidden
        $this->actingAs($this->operatorLine2)
            ->post(route('machines.standby.store', $this->machine1), ['reason' => 'Coba-coba'])
            ->assertForbidden();

        // Owner line operator sets standby -> pending verification
        $this->actingAs($this->operatorLine1)
            ->post(route('machines.standby.store', $this->machine1), ['reason' => 'Tidak ada order hari ini'])
            ->assertRedirect();

        $standby = MachineStandby::where('machine_id', $this->machine1->id)->firstOrFail();
        $this->assertSame(MachineStandby::STATUS_PENDING, $standby->verification_status);
        $this->assertSame('Stand by', $this->machine1->fresh()->machine_status);

        // Appears in /reviews for same-branch verifier
        $this->actingAs($this->verifier)
            ->get(route('reviews'))
            ->assertOk()
            ->assertSee('Tidak ada order hari ini')
            ->assertDontSee('—');

        // Cross-branch verifier receives 404 via BranchPolicy (prevents branch enumeration)
        $this->actingAs($this->verifierBranchB)
            ->post(route('reviews.standby', $standby), ['decision' => 'verified'])
            ->assertNotFound();

        // Verifier cancels standby -> returns machine to Beroperasi & removes SB from today
        $this->actingAs($this->verifier)
            ->post(route('reviews.standby', $standby), [
                'decision' => 'cancelled',
                'reason' => 'Mesin dijadwalkan produksi siang',
            ])
            ->assertRedirect();

        $standby->refresh();
        $this->assertSame(MachineStandby::STATUS_CANCELLED, $standby->verification_status);
        $this->assertSame('Beroperasi', $this->machine1->fresh()->machine_status);
        $this->assertFalse($this->machine1->fresh()->isStandbyOn(today()));
    }

    public function test_same_day_resume_via_scan_qr_cancels_standby_and_opens_inspection(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 9, 0, 0, 'Asia/Jakarta'));

        try {
            $this->actingAs($this->admin)
                ->post(route('machines.standby.store', $this->machine1), ['reason' => 'Pagi tidak dipakai']);

            // Scanning standby QR shows standby prompt on /daily-check
            $this->actingAs($this->operatorLine1)
                ->post(route('daily.scan'), ['lookup' => 'qr', 'code' => $this->machine1->qr_value])
                ->assertRedirect(route('daily'))
                ->assertSessionHas('standby_machine');

            // Clicking resume via QR resumes machine & opens today's inspection
            $this->actingAs($this->operatorLine1)
                ->post(route('daily.resume-standby'), [
                    'lookup' => 'qr',
                    'code' => $this->machine1->qr_value,
                    'resume_note' => 'Order mendadak masuk',
                ])
                ->assertRedirect();

            $this->assertSame('Beroperasi', $this->machine1->fresh()->machine_status);
            $this->assertFalse($this->machine1->fresh()->isStandbyOn(today()));
            $this->assertSame(MachineStandby::STATUS_CANCELLED, MachineStandby::first()->verification_status);
            $this->assertDatabaseHas(Inspection::class, ['machine_id' => $this->machine1->id]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_already_inspected_today_schedules_standby_for_tomorrow_and_monthly_report_renders_sb(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 14, 0, 0, 'Asia/Jakarta'));

        try {
            // Submit inspection on Dec 5 & Dec 22
            Inspection::create([
                'machine_id' => $this->machine1->id,
                'department_id' => $this->deptProd->id,
                'owner_department_id' => $this->deptProd->id,
                'user_id' => $this->operatorLine1->id,
                'submitted_by' => $this->operatorLine1->id,
                'submitted_at' => Carbon::create(2026, 12, 5, 8, 0, 0, 'Asia/Jakarta'),
                'inspection_date' => '2026-12-05',
                'period' => 'daily',
                'status' => 'verified',
                'snapshot' => ['name' => $this->checklist->name, 'items' => $this->checklist->items],
                'answers' => [['key' => 'nozzle', 'value' => 'OK', 'note' => '']],
            ]);

            Inspection::create([
                'machine_id' => $this->machine1->id,
                'department_id' => $this->deptProd->id,
                'owner_department_id' => $this->deptProd->id,
                'user_id' => $this->operatorLine1->id,
                'submitted_by' => $this->operatorLine1->id,
                'submitted_at' => now(),
                'inspection_date' => '2026-12-22',
                'period' => 'daily',
                'status' => 'pending',
                'snapshot' => ['name' => $this->checklist->name, 'items' => $this->checklist->items],
                'answers' => [['key' => 'nozzle', 'value' => 'OK', 'note' => '']],
            ]);

            // Historical standby Dec 10..15
            MachineStandby::create([
                'branch_id' => $this->branch->id,
                'machine_id' => $this->machine1->id,
                'started_on' => '2026-12-10',
                'ended_on' => '2026-12-15',
                'reason' => 'Tidak ada order produksi',
                'set_by' => $this->admin->id,
                'verification_status' => MachineStandby::STATUS_VERIFIED,
                'verified_by' => $this->admin->id,
                'verified_at' => now(),
            ]);

            // Setting standby today after inspection is already submitted starts tomorrow (Dec 23)
            $this->actingAs($this->admin)
                ->post(route('machines.standby.store', $this->machine1), ['reason' => 'Libur akhir tahun']);

            $latestSb = MachineStandby::where('machine_id', $this->machine1->id)->latest('id')->first();
            $this->assertSame('2026-12-23', $latestSb->started_on->toDateString());

            // Verify monthly report matrix: Dec 5 = OK (V), Dec 10..15 = SB, Dec 22 = OK (V)
            $report = app(MonthlyReportService::class)->build($this->machine1, 2026, 12);
            $this->assertTrue($report['has_standby']);
            $this->assertSame(6, $report['summary']['days_standby']);
            $this->assertSame('OK', $report['matrix'][0][5]['value']);
            $this->assertSame('SB', $report['matrix'][0][10]['value']);
            $this->assertSame('SB', $report['matrix'][0][15]['value']);
            $this->assertSame('SB', $report['day_initials'][10]);
            $this->assertSame('OK', $report['matrix'][0][22]['value']);

            // Verify web & print views render SB and have no em dashes
            $this->actingAs($this->admin)
                ->get(route('machines.monthly-report', ['machine' => $this->machine1->id, 'month' => 12, 'year' => 2026]))
                ->assertOk()
                ->assertSee('SB = Standby / Tidak Beroperasi')
                ->assertSee('Standby 10/12 s/d 15/12: Tidak ada order produksi')
                ->assertDontSee('—');

            $this->actingAs($this->admin)
                ->get(route('machines.monthly-report.print', ['machine' => $this->machine1->id, 'month' => 12, 'year' => 2026]))
                ->assertOk()
                ->assertSee('Standby / Tidak Beroperasi')
                ->assertSee('is-sb')
                ->assertDontSee('—');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_admin_machine_edit_syncs_machine_status_with_standby_table(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.save', ['type' => 'machines']), [
                'id' => $this->machine1->id,
                'code' => $this->machine1->code,
                'name' => $this->machine1->name,
                'department_id' => $this->deptProd->id,
                'location_id' => $this->line1->id,
                'form_name' => $this->checklist->name,
                'machine_status' => 'Stand by',
                'active' => 1,
            ])
            ->assertRedirect();

        $this->assertTrue($this->machine1->fresh()->isStandbyOn(today()));
        $this->assertDatabaseHas(MachineStandby::class, [
            'machine_id' => $this->machine1->id,
            'verification_status' => MachineStandby::STATUS_VERIFIED,
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.save', ['type' => 'machines']), [
                'id' => $this->machine1->id,
                'code' => $this->machine1->code,
                'name' => $this->machine1->name,
                'department_id' => $this->deptProd->id,
                'location_id' => $this->line1->id,
                'form_name' => $this->checklist->name,
                'machine_status' => 'Beroperasi',
                'active' => 1,
            ])
            ->assertRedirect();

        $this->assertFalse($this->machine1->fresh()->isStandbyOn(today()));
    }
}
