<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Checklist;
use App\Models\Department;
use App\Models\Location;
use App\Models\Machine;
use App\Models\MaintenanceSchedule;
use App\Models\User;
use App\Models\UserModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PerformanceRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_has_module_memoizes_queries_and_my_assets_monitoring_and_admin_avoid_n_plus_one(): void
    {
        $branch = Branch::firstOrCreate(['name' => 'Cabang Utama']);
        $dept = Department::create(['name' => 'Produksi', 'branch_id' => $branch->id, 'active' => true]);
        $loc = Location::create(['name' => 'Line 1 Body 4', 'area' => 'Pabrik', 'branch_id' => $branch->id, 'active' => true]);
        $checklist = Checklist::create([
            'branch_id' => $branch->id,
            'name' => 'PRD Maintenance - GMAW',
            'items' => [['key' => 'nozzle', 'title' => 'Nozzle', 'standard' => 'Bersih', 'type' => 'condition']],
            'active' => true,
        ]);

        // Seed 35 machines to prove pagination (25/page) & absence of N+1 queries
        for ($i = 1; $i <= 35; $i++) {
            $code = sprintf('GMAW-%03d', $i);
            $m = Machine::create([
                'branch_id' => $branch->id,
                'department_id' => $dept->id,
                'location_id' => $loc->id,
                'code' => $code,
                'name' => 'GMAW',
                'form_name' => $checklist->name,
                'qr_value' => "GMAW / {$code} / {$checklist->name}",
                'active' => true,
            ]);
            MaintenanceSchedule::create([
                'machine_id' => $m->id,
                'checklist_id' => $checklist->id,
                'period' => 'daily',
                'starts_on' => '2026-01-01',
                'weekdays' => [1, 2, 3, 4, 5, 6, 7],
                'active' => true,
            ]);
        }

        $operator = User::create([
            'name' => 'Operator Perf',
            'username' => 'op.perf',
            'email' => 'op.perf@test.example',
            'password' => Hash::make('password1234'),
            'branch_id' => $branch->id,
            'department_id' => $dept->id,
            'location_id' => $loc->id,
            'active' => true,
        ]);
        UserModule::create(['user_id' => $operator->id, 'module' => 'daily']);
        UserModule::create(['user_id' => $operator->id, 'module' => 'monitoring']);

        $admin = User::create([
            'name' => 'Admin Perf',
            'username' => 'admin.perf',
            'email' => 'admin.perf@test.example',
            'password' => Hash::make('password1234'),
            'is_admin' => true,
            'active' => true,
        ]);

        // 1. User::hasModule() repeated 20 times only triggers 1 SQL query
        $freshOp = $operator->fresh();
        DB::flushQueryLog();
        DB::enableQueryLog();
        for ($n = 0; $n < 20; $n++) {
            $this->assertTrue($freshOp->hasModule('daily'));
            $this->assertFalse($freshOp->hasModule('master'));
        }
        $this->assertLessThanOrEqual(1, count(DB::getQueryLog()));

        // 2. Non-admin /my-assets stays under 15 queries (previously 2,172!) and paginates at 25/page
        DB::flushQueryLog();
        $resAssets = $this->actingAs($operator)->get(route('my-assets'))->assertOk();
        $myAssetsQueries = count(DB::getQueryLog());
        $this->assertLessThanOrEqual(15, $myAssetsQueries, "Expected <= 15 queries on /my-assets, got {$myAssetsQueries}");
        $resAssets->assertSee('GMAW-001')->assertDontSee('GMAW-030');

        // 3. /monitoring stays under 15 queries and paginates at 25/page
        DB::flushQueryLog();
        $resMon = $this->actingAs($admin)->get(route('dashboard'))->assertOk();
        $monQueries = count(DB::getQueryLog());
        $this->assertLessThanOrEqual(15, $monQueries, "Expected <= 15 queries on /monitoring, got {$monQueries}");
        $resMon->assertSee('GMAW-001')->assertDontSee('GMAW-030');

        // 4. /admin?tab=machines and /admin?tab=schedules stay under 12 queries (previously 51!)
        DB::flushQueryLog();
        $this->actingAs($admin)->get(route('admin', ['tab' => 'machines']))->assertOk();
        $adminMachineQ = count(DB::getQueryLog());
        $this->assertLessThanOrEqual(12, $adminMachineQ, "Expected <= 12 queries on /admin?tab=machines, got {$adminMachineQ}");

        DB::flushQueryLog();
        $this->actingAs($admin)->get(route('admin', ['tab' => 'schedules']))->assertOk();
        $adminSchedQ = count(DB::getQueryLog());
        $this->assertLessThanOrEqual(12, $adminSchedQ, "Expected <= 12 queries on /admin?tab=schedules, got {$adminSchedQ}");
    }
}
