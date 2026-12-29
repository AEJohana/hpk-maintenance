<?php

namespace Tests\Feature;

use App\Models\AccessRole;
use App\Models\Branch;
use App\Models\Checklist;
use App\Models\Inspection;
use App\Models\Location;
use App\Models\Machine;
use App\Models\MaintenanceSchedule;
use App\Models\RepairRequest;
use App\Models\TransferRequest;
use App\Models\User;
use App\Models\UserModule;
use App\Services\DailyReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MultiLocationUserTest extends TestCase
{
    use RefreshDatabase;

    private int $branchId;

    private User $admin;

    private Location $locA;

    private Location $locB;

    private Location $locC;

    private Location $locD;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(now()->setDate(2026, 12, 24)->setTime(9, 0));

        $this->branchId = Branch::first()->id;
        $this->locA = Location::create(['name' => 'Line 1 Body', 'area' => 'Gedung A', 'branch_id' => $this->branchId, 'active' => true]);
        $this->locB = Location::create(['name' => 'Line 1 Subframe', 'area' => 'Gedung A', 'branch_id' => $this->branchId, 'active' => true]);
        $this->locC = Location::create(['name' => 'Line 2 Press', 'area' => 'Gedung B', 'branch_id' => $this->branchId, 'active' => true]);
        $this->locD = Location::create(['name' => 'Line 3 Paint', 'area' => 'Gedung C', 'branch_id' => $this->branchId, 'active' => true]);

        $this->admin = User::create([
            'name' => 'Admin Multi',
            'username' => 'admin.multi',
            'email' => 'admin.multi@example.test',
            'password' => Hash::make('password1234'),
            'is_admin' => true,
            'role' => 'admin',
            'active' => true,
            'role_id' => AccessRole::where('type', 'admin')->first()->id,
            'branch_id' => null,
        ]);
    }

    private function createMachine(string $code, Location $loc, Checklist $checklist): Machine
    {
        $machine = Machine::create([
            'branch_id' => $this->branchId,
            'code' => $code,
            'name' => 'Mesin '.$code,
            'qr_value' => "Mesin {$code} / {$code} / {$checklist->name}",
            'department_id' => null,
            'location_id' => $loc->id,
            'active' => true,
        ]);

        MaintenanceSchedule::create([
            'machine_id' => $machine->id,
            'checklist_id' => $checklist->id,
            'period' => 'daily',
            'starts_on' => '2026-01-01',
            'weekdays' => [1, 2, 3, 4, 5, 6, 7],
            'active' => true,
        ]);

        return $machine;
    }

    private function samplePngSignature(): string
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

    public function test_admin_can_assign_multiple_locations_to_one_user_and_departments_tab_is_removed(): void
    {
        // Tab departments tidak tersedia lagi (404)
        $this->actingAs($this->admin)->get(route('admin', ['tab' => 'departments']))->assertNotFound();

        // Tab default admin bukan Bagian
        $res = $this->actingAs($this->admin)->get(route('admin'))->assertOk();
        $res->assertDontSee('tab=departments');

        // Membuat akun modul daily tanpa memilih lokasi gagal validasi
        $this->actingAs($this->admin)->post(route('admin.save', 'users'), [
            'name' => 'Operator Tanpa Lokasi',
            'username' => 'op.noloc',
            'password' => 'password1234',
            'is_admin' => 0,
            'active' => 1,
            'modules' => ['daily'],
        ])->assertSessionHasErrors('location_ids');

        // Membuat 1 akun PIC memegang 3 area/lokasi sekaligus (tanpa Bagian)
        $this->actingAs($this->admin)->post(route('admin.save', 'users'), [
            'name' => 'Budi Multi Area',
            'username' => 'budi.multi',
            'position' => 'Kepala Regu Multi Line',
            'password' => 'password1234',
            'is_admin' => 0,
            'active' => 1,
            'location_ids' => [$this->locA->id, $this->locB->id, $this->locC->id],
            'modules' => ['daily', 'monitoring'],
        ])->assertRedirect(route('admin', ['tab' => 'users']));

        $budi = User::where('username', 'budi.multi')->firstOrFail();
        $this->assertNull($budi->department_id);
        $this->assertEqualsCanonicalizing([$this->locA->id, $this->locB->id, $this->locC->id], $budi->assignedLocationIds());
        $this->assertTrue($budi->hasLocation($this->locA->id));
        $this->assertTrue($budi->hasLocation($this->locB->id));
        $this->assertTrue($budi->hasLocation($this->locC->id));
        $this->assertFalse($budi->hasLocation($this->locD->id));

        // Daftar akun menampilkan area/lokasi user tanpa kolom Bagian
        $list = $this->actingAs($this->admin)->get(route('admin', ['tab' => 'users']))->assertOk();
        $list->assertSee('Line 1 Body')->assertSee('Line 1 Subframe')->assertSee('Line 2 Press');
    }

    public function test_multi_location_user_sees_all_assigned_areas_and_chooses_transfer_target_for_external_machine(): void
    {
        $checklist = Checklist::create([
            'branch_id' => $this->branchId,
            'name' => 'Daily Multi Check',
            'items' => [['label' => 'Kebersihan', 'type' => 'condition', 'unit' => '']],
            'active' => true,
        ]);

        $mA = $this->createMachine('MC-A1', $this->locA, $checklist);
        $mB = $this->createMachine('MC-B1', $this->locB, $checklist);
        $mD = $this->createMachine('MC-D1', $this->locD, $checklist);

        $pic = User::create([
            'name' => 'PIC 2 Area',
            'username' => 'pic.dua',
            'password' => Hash::make('password1234'),
            'is_admin' => false,
            'role' => 'department',
            'active' => true,
            'branch_id' => $this->branchId,
            'department_id' => null,
        ]);
        $pic->syncLocations([$this->locA->id, $this->locB->id]);
        foreach (['daily', 'monitoring'] as $mod) {
            UserModule::create(['user_id' => $pic->id, 'module' => $mod]);
        }

        $verifier = User::create([
            'name' => 'Verifier MTC',
            'username' => 'verif.mtc',
            'password' => Hash::make('password1234'),
            'is_admin' => false,
            'role' => 'maintenance',
            'active' => true,
            'branch_id' => $this->branchId,
        ]);
        foreach (['verification', 'transfers', 'monitoring'] as $mod) {
            UserModule::create(['user_id' => $verifier->id, 'module' => $mod]);
        }

        // 1. /my-assets & /monitoring menampilkan MC-A1 dan MC-B1, tidak menampilkan MC-D1
        $this->actingAs($pic)->get(route('my-assets'))->assertOk()
            ->assertSee('MC-A1')->assertSee('MC-B1')->assertDontSee('MC-D1');

        $this->actingAs($pic)->get(route('dashboard'))->assertOk()
            ->assertSee('MC-A1')->assertSee('MC-B1')->assertDontSee('MC-D1');

        // Filter 1 lokasi di /my-assets
        $this->actingAs($pic)->get(route('my-assets', ['location_id' => $this->locB->id]))->assertOk()
            ->assertSee('MC-B1')->assertDontSee('MC-A1');

        // Reminder mencakup 2 mesin (A & B)
        $rem = app(DailyReminderService::class)->statusFor($pic->fresh());
        $this->assertTrue($rem['eligible']);
        $this->assertSame(2, $rem['due_total']);

        // 2. Scan mesin milik sendiri di lokasi ke-2 (locB) -> normal, TIDAK memicu transfer
        $this->actingAs($pic)->post(route('daily.scan'), ['code' => $mB->qr_value, 'lookup' => 'qr'])->assertRedirect();
        $inspB = Inspection::where('machine_id', $mB->id)->firstOrFail();
        $this->actingAs($pic)->post(route('inspections.save', $inspB), [
            'action' => 'submit',
            'answers' => [['value' => 'OK', 'note' => '']],
            'completion_photo' => UploadedFile::fake()->image('proof_b.jpg'),
        ])->assertRedirect();
        $this->assertSame(0, TransferRequest::where('machine_id', $mB->id)->count());

        // 3. Scan mesin dari luar area (locD) -> tolak lokasi luar, terima lokasi milik user (locB)
        $this->actingAs($pic)->post(route('daily.scan'), ['code' => $mD->qr_value, 'lookup' => 'qr'])->assertRedirect();
        $inspD = Inspection::where('machine_id', $mD->id)->firstOrFail();

        $this->actingAs($pic)->post(route('inspections.save', $inspD), [
            'action' => 'submit',
            'transfer_to_location_id' => $this->locC->id, // bukan milik PIC!
            'answers' => [['value' => 'OK', 'note' => '']],
            'completion_photo' => UploadedFile::fake()->image('proof_d_bad.jpg'),
        ])->assertSessionHasErrors('transfer_to_location_id');

        $this->actingAs($pic)->post(route('inspections.save', $inspD), [
            'action' => 'submit',
            'transfer_to_location_id' => $this->locB->id, // lokasi ke-2 milik PIC
            'answers' => [['value' => 'OK', 'note' => '']],
            'completion_photo' => UploadedFile::fake()->image('proof_d.jpg'),
        ])->assertRedirect();

        $transfer = TransferRequest::where('machine_id', $mD->id)->firstOrFail();
        $this->assertSame($this->locD->id, (int) $transfer->from_location_id);
        $this->assertSame($this->locB->id, (int) $transfer->to_location_id);
        $this->assertNull($transfer->from_department_id);

        // 4. Verifikator menyetujui -> lokasi mesin berubah ke locB
        $this->actingAs($verifier)->post(route('reviews.transfer', $transfer), [
            'decision' => 'approved',
            'to_location_id' => $this->locB->id,
            'reason' => 'Mesin dipindahkan sesuai aktual lapangan',
        ])->assertRedirect();

        $this->assertSame($this->locB->id, (int) $mD->fresh()->location_id);
    }

    public function test_ppm_function_head_is_scoped_by_multi_location(): void
    {
        $head = User::create([
            'name' => 'Kepala Fungsi AB',
            'username' => 'kafung.ab',
            'password' => Hash::make('password1234'),
            'is_admin' => false,
            'role' => 'department',
            'active' => true,
            'branch_id' => $this->branchId,
        ]);
        $head->syncLocations([$this->locA->id, $this->locB->id]);
        UserModule::create(['user_id' => $head->id, 'module' => 'ppm_function_head']);

        $requesterB = User::create([
            'name' => 'Pemohon B',
            'username' => 'pemohon.b',
            'password' => Hash::make('password1234'),
            'is_admin' => false,
            'role' => 'department',
            'active' => true,
            'branch_id' => $this->branchId,
        ]);
        $requesterB->syncLocations([$this->locB->id]);
        UserModule::create(['user_id' => $requesterB->id, 'module' => 'ppm_request']);

        $requesterD = User::create([
            'name' => 'Pemohon D',
            'username' => 'pemohon.d',
            'password' => Hash::make('password1234'),
            'is_admin' => false,
            'role' => 'department',
            'active' => true,
            'branch_id' => $this->branchId,
        ]);
        $requesterD->syncLocations([$this->locD->id]);
        UserModule::create(['user_id' => $requesterD->id, 'module' => 'ppm_request']);

        // Pemohon B mengajukan PPM di locB tanpa department_id (section_name otomatis dari area locB)
        $this->actingAs($requesterB)->post(route('ppm.store'), [
            'machine_name' => 'Las CO2 B',
            'machine_code' => 'LAS-B01',
            'location_id' => $this->locB->id,
            'broken_date' => '2026-12-24',
            'broken_time' => '08:30',
            'urgency' => RepairRequest::URGENCY_NORMAL,
            'damage_description' => 'Wire feeder macet',
            'signature' => $this->samplePngSignature(),
        ])->assertRedirect();

        $ppmB = RepairRequest::where('machine_code', 'LAS-B01')->firstOrFail();
        $this->assertNull($ppmB->department_id);
        $this->assertSame('Gedung A', $ppmB->section_name);
        $this->assertSame('Line 1 Subframe', $ppmB->sub_section_name);

        // Pemohon D mengajukan PPM di locD (di luar area Kepala Fungsi AB)
        $this->actingAs($requesterD)->post(route('ppm.store'), [
            'machine_name' => 'Oven Cat D',
            'machine_code' => 'OVN-D01',
            'location_id' => $this->locD->id,
            'broken_date' => '2026-12-24',
            'broken_time' => '08:45',
            'urgency' => RepairRequest::URGENCY_NORMAL,
            'damage_description' => 'Burner mati',
            'signature' => $this->samplePngSignature(),
        ])->assertRedirect();

        $ppmD = RepairRequest::where('machine_code', 'OVN-D01')->firstOrFail();

        // Kepala Fungsi AB dapat melihat & mengetahui PPM di locB, tetapi 403 untuk locD
        $this->actingAs($head)->get(route('ppm.show', $ppmB))->assertOk();
        $this->actingAs($head)->get(route('ppm.show', $ppmD))->assertForbidden();

        $this->actingAs($head)->post(route('ppm.know', $ppmB), [
            'decision' => 'approved',
            'signature' => $this->samplePngSignature(),
        ])->assertRedirect(route('ppm.show', $ppmB));

        $this->assertSame(RepairRequest::STATUS_WAITING_MAINTENANCE, $ppmB->fresh()->status);
    }
}
