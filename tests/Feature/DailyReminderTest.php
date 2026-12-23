<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Checklist;
use App\Models\Department;
use App\Models\Inspection;
use App\Models\Location;
use App\Models\Machine;
use App\Models\MaintenanceSchedule;
use App\Models\ReminderSetting;
use App\Models\User;
use App\Models\UserModule;
use App\Services\DailyReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DailyReminderTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Department $dept;

    private Location $lineA;

    private Location $lineB;

    private Checklist $checklist;

    private Machine $machineA1;

    private Machine $machineB1;

    private User $operatorA;

    private User $monitoringOnly;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::firstOrCreate(['name' => 'Cabang Utama']);
        $this->dept = Department::create(['name' => 'Produksi', 'branch_id' => $this->branch->id, 'active' => true]);
        $this->lineA = Location::create(['name' => 'Line 1 Body 4', 'area' => 'Pabrik', 'branch_id' => $this->branch->id, 'active' => true]);
        $this->lineB = Location::create(['name' => 'Line 2 Subframe 2', 'area' => 'Pabrik', 'branch_id' => $this->branch->id, 'active' => true]);

        $this->checklist = Checklist::create([
            'branch_id' => $this->branch->id,
            'name' => 'PRD Maintenance - GMAW',
            'items' => [['title' => 'Nozzle', 'standard' => 'Tanpa kerak', 'type' => 'condition']],
            'active' => true,
        ]);

        $this->machineA1 = Machine::create([
            'branch_id' => $this->branch->id,
            'department_id' => $this->dept->id,
            'location_id' => $this->lineA->id,
            'code' => 'GMAW-003',
            'name' => 'GMAW',
            'form_name' => $this->checklist->name,
            'qr_value' => 'GMAW / GMAW-003 / PRD Maintenance - GMAW',
            'active' => true,
        ]);

        $this->machineB1 = Machine::create([
            'branch_id' => $this->branch->id,
            'department_id' => $this->dept->id,
            'location_id' => $this->lineB->id,
            'code' => 'GMAW-008',
            'name' => 'GMAW',
            'form_name' => $this->checklist->name,
            'qr_value' => 'GMAW / GMAW-008 / PRD Maintenance - GMAW',
            'active' => true,
        ]);

        foreach ([$this->machineA1, $this->machineB1] as $m) {
            MaintenanceSchedule::create([
                'machine_id' => $m->id,
                'checklist_id' => $this->checklist->id,
                'period' => 'daily',
                'starts_on' => '2026-01-01',
                'weekdays' => [1, 2, 3, 4, 5, 6, 7],
                'active' => true,
            ]);
        }

        $this->operatorA = User::create([
            'name' => 'Operator Line A',
            'username' => 'op.linea',
            'email' => 'op.linea@test.example',
            'password' => Hash::make('password1234'),
            'branch_id' => $this->branch->id,
            'department_id' => $this->dept->id,
            'location_id' => $this->lineA->id,
            'active' => true,
        ]);
        UserModule::create(['user_id' => $this->operatorA->id, 'module' => 'daily']);

        $this->monitoringOnly = User::create([
            'name' => 'Viewer Monitoring',
            'username' => 'viewer',
            'email' => 'viewer@test.example',
            'password' => Hash::make('password1234'),
            'branch_id' => $this->branch->id,
            'department_id' => $this->dept->id,
            'location_id' => $this->lineA->id,
            'active' => true,
        ]);
        UserModule::create(['user_id' => $this->monitoringOnly->id, 'module' => 'monitoring']);

        $this->admin = User::create([
            'name' => 'Administrator',
            'username' => 'admin.reminder',
            'email' => 'admin@test.example',
            'password' => Hash::make('password1234'),
            'is_admin' => true,
            'active' => true,
        ]);
    }

    public function test_reminder_settings_table_follows_mstrs_prefix(): void
    {
        $this->assertTrue(Schema::hasTable('mstrs_reminder_settings'));
    }

    public function test_daily_operator_gets_reminder_in_window_and_stops_when_submitted(): void
    {
        // Tuesday 08:00 WIB (within default 07:30 - 16:00, weekdays 1..6)
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 8, 0, 0, 'Asia/Jakarta'));

        try {
            $res = $this->actingAs($this->operatorA)
                ->getJson(route('reminders.status'))
                ->assertOk()
                ->assertJson([
                    'eligible' => true,
                    'should_remind' => true,
                    'due_total' => 1,
                    'completed_count' => 0,
                    'unchecked_count' => 1,
                    'draft_count' => 0,
                    'pending_count' => 1,
                    'scope_label' => 'Line 1 Body 4',
                    'config' => [
                        'enabled' => true,
                        'start_time' => '07:30',
                        'end_time' => '16:00',
                        'repeat_minutes' => 30,
                    ],
                ]);

            $this->assertSame('GMAW-003', $res->json('sample_machines.0.code'));

            // Draft inspection still requires reminder to finish & submit
            $inspection = Inspection::create([
                'machine_id' => $this->machineA1->id,
                'department_id' => $this->dept->id,
                'owner_department_id' => $this->dept->id,
                'user_id' => $this->operatorA->id,
                'inspection_date' => today(),
                'period' => 'daily',
                'status' => 'draft',
                'snapshot' => ['name' => $this->checklist->name, 'items' => []],
            ]);

            $this->actingAs($this->operatorA)
                ->getJson(route('reminders.status'))
                ->assertOk()
                ->assertJson([
                    'should_remind' => true,
                    'draft_count' => 1,
                    'pending_count' => 1,
                ]);

            // Once submitted, reminder stops automatically
            $inspection->update([
                'status' => 'pending',
                'submitted_by' => $this->operatorA->id,
                'submitted_at' => now(),
            ]);

            $this->actingAs($this->operatorA)
                ->getJson(route('reminders.status'))
                ->assertOk()
                ->assertJson([
                    'should_remind' => false,
                    'completed_count' => 1,
                    'pending_count' => 0,
                ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_reminder_respects_time_window_weekdays_and_target_audience(): void
    {
        $service = app(DailyReminderService::class);

        // Before 07:30 -> should_remind = false
        $early = $service->statusFor($this->operatorA, Carbon::create(2026, 12, 22, 7, 0, 0, 'Asia/Jakarta'));
        $this->assertFalse($early['should_remind']);
        $this->assertFalse($early['in_time_window']);

        // After 16:00 -> should_remind = false
        $late = $service->statusFor($this->operatorA, Carbon::create(2026, 12, 22, 16, 30, 0, 'Asia/Jakarta'));
        $this->assertFalse($late['should_remind']);

        // Sunday (day 7) with default weekdays [1..6] -> should_remind = false
        $sunday = $service->statusFor($this->operatorA, Carbon::create(2026, 12, 27, 9, 0, 0, 'Asia/Jakarta'));
        $this->assertFalse($sunday['should_remind']);
        $this->assertFalse($sunday['in_weekday']);

        // Monitoring-only user (without daily module) -> not eligible
        $viewer = $service->statusFor($this->monitoringOnly, Carbon::create(2026, 12, 22, 9, 0, 0, 'Asia/Jakarta'));
        $this->assertFalse($viewer['eligible']);
        $this->assertFalse($viewer['should_remind']);

        // Admin without department/location -> not eligible (no spam for all factory machines)
        $adminStatus = $service->statusFor($this->admin, Carbon::create(2026, 12, 22, 9, 0, 0, 'Asia/Jakarta'));
        $this->assertFalse($adminStatus['eligible']);
        $this->assertFalse($adminStatus['should_remind']);
    }

    public function test_admin_can_configure_reminder_settings_and_operator_cannot(): void
    {
        // Regular operator is forbidden from admin reminder settings
        $this->actingAs($this->operatorA)
            ->get(route('admin.reminders.edit'))
            ->assertForbidden();

        // Admin can view settings page without em dashes
        $this->actingAs($this->admin)
            ->get(route('admin.reminders.edit'))
            ->assertOk()
            ->assertSee('Pengingat Pemeriksaan Harian')
            ->assertDontSee('—');

        // Validation rejects end_time <= start_time
        $this->actingAs($this->admin)
            ->post(route('admin.reminders.update'), [
                'enabled' => '1',
                'start_time' => '10:00',
                'end_time' => '09:00',
                'repeat_minutes' => 60,
                'weekdays' => [1, 2, 3, 4, 5],
                'title' => 'Pengingat Pagi',
            ])
            ->assertSessionHasErrors('end_time');

        // Valid update persists to mstrs_reminder_settings and writes audit log
        $this->actingAs($this->admin)
            ->post(route('admin.reminders.update'), [
                'enabled' => '1',
                'start_time' => '08:00',
                'end_time' => '15:30',
                'repeat_minutes' => 60,
                'weekdays' => [1, 2, 3, 4, 5],
                'sound_enabled' => '1',
                'title' => 'Cek Mesin Pagi HPK',
                'message' => 'Mohon lakukan pemeriksaan sebelum produksi dimulai.',
            ])
            ->assertRedirect(route('admin.reminders.edit'));

        $setting = ReminderSetting::forBranch($this->branch->id);
        $this->assertTrue($setting->enabled);
        $this->assertSame('08:00', $setting->start_time);
        $this->assertSame('15:30', $setting->end_time);
        $this->assertSame(60, $setting->repeat_minutes);
        $this->assertSame([1, 2, 3, 4, 5], $setting->weekdays);
        $this->assertSame('Cek Mesin Pagi HPK', $setting->title);
        $this->assertDatabaseHas(ActivityLog::class, ['action' => 'reminder_settings_updated']);
    }

    public function test_layout_renders_reminder_banner_container_only_for_daily_operators(): void
    {
        $this->actingAs($this->operatorA)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('id="js-daily-reminder-banner"', false)
            ->assertDontSee('—');

        $this->actingAs($this->monitoringOnly)
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('id="js-daily-reminder-banner"', false);
    }
}
