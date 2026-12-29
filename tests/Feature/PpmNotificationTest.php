<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Location;
use App\Models\Machine;
use App\Models\RepairRequest;
use App\Models\User;
use App\Models\UserModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PpmNotificationTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Department $deptProd;

    private Department $deptOther;

    private Location $loc;

    private Location $locOther;

    private Machine $machine;

    private User $requesterProd;

    private User $requesterOther;

    private User $funcHeadProd;

    private User $funcHeadOther;

    private User $maintenance;

    private User $mtcHead;

    private User $nonPpmUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::firstOrCreate(['name' => 'Cabang Utama']);
        $this->deptProd = Department::create(['name' => 'Produksi', 'branch_id' => $this->branch->id, 'active' => true]);
        $this->deptOther = Department::create(['name' => 'QC', 'branch_id' => $this->branch->id, 'active' => true]);
        $this->loc = Location::create(['name' => 'Line 1 Body 4', 'area' => 'Pabrik', 'branch_id' => $this->branch->id, 'active' => true]);
        $this->locOther = Location::create(['name' => 'Line QC Lab', 'area' => 'Gedung QC', 'branch_id' => $this->branch->id, 'active' => true]);

        $this->machine = Machine::create([
            'branch_id' => $this->branch->id,
            'department_id' => $this->deptProd->id,
            'location_id' => $this->loc->id,
            'code' => 'GMAW-003',
            'name' => 'GMAW',
            'qr_value' => 'GMAW / GMAW-003 / PRD Maintenance - GMAW',
            'active' => true,
        ]);

        $this->requesterProd = $this->makeUser('Pemohon Prod', 'req.prod@test.example', $this->loc->id, 'ppm_request');
        $this->requesterOther = $this->makeUser('Pemohon QC', 'req.qc@test.example', $this->locOther->id, 'ppm_request');
        $this->funcHeadProd = $this->makeUser('Kepala Fungsi Prod', 'fh.prod@test.example', $this->loc->id, 'ppm_function_head');
        $this->funcHeadOther = $this->makeUser('Kepala Fungsi QC', 'fh.qc@test.example', $this->locOther->id, 'ppm_function_head');
        $this->maintenance = $this->makeUser('Teknisi MTC', 'mtc@test.example', null, 'ppm_maintenance');
        $this->mtcHead = $this->makeUser('Kepala MTC', 'mtc.head@test.example', null, 'ppm_maintenance_head');
        $this->nonPpmUser = $this->makeUser('Monitoring Only', 'mon@test.example', $this->loc->id, 'monitoring');
    }

    private function makeUser(string $name, string $email, ?int $locationId, string $module): User
    {
        $user = User::create([
            'name' => $name,
            'username' => strstr($email, '@', true) ?: $email,
            'email' => $email,
            'password' => Hash::make('password1234'),
            'branch_id' => $this->branch->id,
            'location_id' => $locationId,
            'active' => true,
        ]);
        if ($locationId) {
            $user->syncLocations([$locationId]);
        }
        UserModule::create(['user_id' => $user->id, 'module' => $module]);

        return $user;
    }

    public function test_ppm_notifications_only_appear_for_the_active_role_at_each_stage(): void
    {
        $ppm = RepairRequest::create([
            'branch_id' => $this->branch->id,
            'department_id' => $this->deptProd->id,
            'location_id' => $this->loc->id,
            'machine_id' => $this->machine->id,
            'machine_name' => $this->machine->name,
            'machine_code' => $this->machine->code,
            'section_name' => $this->deptProd->name,
            'sub_section_name' => $this->loc->name,
            'urgency' => RepairRequest::URGENCY_MENDESAK,
            'broken_at' => now(),
            'damage_description' => 'Wire feeder macet total',
            'status' => RepairRequest::STATUS_WAITING_FUNCTION_HEAD,
            'requested_by' => $this->requesterProd->id,
            'requested_by_name' => $this->requesterProd->name,
            'requested_at' => now(),
        ]);

        // Stage 1: waiting_function_head -> ONLY Kepala Fungsi Produksi notified
        $this->actingAs($this->funcHeadProd)->getJson(route('ppm.notifications.status'))
            ->assertOk()
            ->assertJson([
                'eligible' => true,
                'has_notifications' => true,
                'action_count' => 1,
                'urgent_count' => 1,
                'badge_count' => 1,
                'config' => ['repeat_minutes' => 15],
            ]);

        foreach ([$this->funcHeadOther, $this->maintenance, $this->mtcHead, $this->requesterProd, $this->nonPpmUser] as $other) {
            $this->actingAs($other)->getJson(route('ppm.notifications.status'))
                ->assertOk()
                ->assertJson(['has_notifications' => false, 'action_count' => 0]);
        }

        // Stage 2: waiting_maintenance -> ONLY Maintenance notified
        $ppm->update(['status' => RepairRequest::STATUS_WAITING_MAINTENANCE, 'known_by' => $this->funcHeadProd->id, 'known_at' => now()]);

        $this->actingAs($this->maintenance)->getJson(route('ppm.notifications.status'))
            ->assertOk()
            ->assertJson([
                'has_notifications' => true,
                'action_count' => 1,
                'urgent_count' => 1,
                'badge_count' => 1,
            ]);

        foreach ([$this->funcHeadProd, $this->mtcHead, $this->requesterProd] as $other) {
            $this->actingAs($other)->getJson(route('ppm.notifications.status'))
                ->assertOk()
                ->assertJson(['has_notifications' => false, 'action_count' => 0]);
        }

        // Stage 2b: in_progress -> Maintenance alert banner clears (already accepted), sidebar badge stays 1
        $ppm->update(['status' => RepairRequest::STATUS_IN_PROGRESS, 'received_by' => $this->maintenance->id, 'received_at' => now()]);

        $this->actingAs($this->maintenance)->getJson(route('ppm.notifications.status'))
            ->assertOk()
            ->assertJson([
                'has_notifications' => false,
                'action_count' => 0,
                'in_progress_count' => 1,
                'badge_count' => 1,
            ]);

        // Stage 3: waiting_maintenance_head -> ONLY Kepala Maintenance notified
        $ppm->update(['status' => RepairRequest::STATUS_WAITING_MAINTENANCE_HEAD, 'reported_by' => $this->maintenance->id, 'reported_at' => now()]);

        $this->actingAs($this->mtcHead)->getJson(route('ppm.notifications.status'))
            ->assertOk()
            ->assertJson([
                'has_notifications' => true,
                'action_count' => 1,
                'badge_count' => 1,
            ]);

        foreach ([$this->funcHeadProd, $this->maintenance, $this->requesterProd] as $other) {
            $this->actingAs($other)->getJson(route('ppm.notifications.status'))
                ->assertOk()
                ->assertJson(['has_notifications' => false, 'action_count' => 0]);
        }

        // Stage 4: waiting_handover -> ONLY Pemohon (Produksi) notified, NOT QC requester
        $ppm->update(['status' => RepairRequest::STATUS_WAITING_HANDOVER, 'approved_by' => $this->mtcHead->id, 'approved_at' => now()]);

        $this->actingAs($this->requesterProd)->getJson(route('ppm.notifications.status'))
            ->assertOk()
            ->assertJson([
                'has_notifications' => true,
                'action_count' => 1,
                'badge_count' => 1,
            ]);

        foreach ([$this->requesterOther, $this->funcHeadProd, $this->maintenance, $this->mtcHead] as $other) {
            $this->actingAs($other)->getJson(route('ppm.notifications.status'))
                ->assertOk()
                ->assertJson(['has_notifications' => false, 'action_count' => 0]);
        }

        // Stage 5: completed -> nobody notified, badge 0
        $ppm->update(['status' => RepairRequest::STATUS_COMPLETED, 'handover_by' => $this->requesterProd->id, 'handover_received_at' => now()]);

        foreach ([$this->requesterProd, $this->funcHeadProd, $this->maintenance, $this->mtcHead] as $u) {
            $this->actingAs($u)->getJson(route('ppm.notifications.status'))
                ->assertOk()
                ->assertJson(['has_notifications' => false, 'action_count' => 0, 'badge_count' => 0]);
        }
    }

    public function test_layout_renders_ppm_notification_banner_only_for_ppm_users(): void
    {
        $this->actingAs($this->maintenance)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('id="js-ppm-notification-banner"', false)
            ->assertSee('js-ppm-nav-badge', false)
            ->assertDontSee('—');

        $this->actingAs($this->nonPpmUser)
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('id="js-ppm-notification-banner"', false);
    }
}
