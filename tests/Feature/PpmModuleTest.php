<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Component;
use App\Models\Department;
use App\Models\Location;
use App\Models\Machine;
use App\Models\RepairRequest;
use App\Models\User;
use App\Models\UserModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PpmModuleTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private Department $dept;
    private Location $loc;
    private Machine $machine;
    private Component $component;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->branch = Branch::firstOrCreate(['name' => 'Cabang Utama']);
        $this->dept = Department::firstOrCreate(['name' => 'Produksi'], ['branch_id' => $this->branch->id, 'active' => true]);
        $this->loc = Location::firstOrCreate(['name' => 'Line 1 Body 4', 'branch_id' => $this->branch->id], ['area' => 'Pabrik', 'active' => true]);

        $this->machine = Machine::create([
            'branch_id' => $this->branch->id,
            'department_id' => $this->dept->id,
            'location_id' => $this->loc->id,
            'code' => 'GMAW-003',
            'name' => 'GMAW',
            'form_name' => 'PRD Maintenance - GMAW',
            'qr_value' => 'GMAW / GMAW-003 / PRD Maintenance - GMAW',
            'active' => true,
        ]);

        $this->component = Component::create([
            'machine_id' => $this->machine->id,
            'code' => 'SP-WIRE-01',
            'name' => 'Wire Feeder Motor',
            'specification' => '24V DC',
            'quantity' => 1,
            'condition' => 'Baik',
            'active' => true,
        ]);
    }

    private function validSignatureDataUrl(): string
    {
        // Valid 1x1 PNG binary encoded as base64 (> 64 bytes)
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
        );

        return 'data:image/png;base64,'.base64_encode($png);
    }

    private function makeUser(array $modules = [], bool $admin = false, ?int $branchId = null, ?int $deptId = null, string $position = 'Staf'): User
    {
        $uid = uniqid('ppm_');
        $user = User::create([
            'name' => $position.' '.$uid,
            'username' => $uid,
            'email' => $uid.'@test.example',
            'password' => Hash::make('password1234'),
            'is_admin' => $admin,
            'active' => true,
            'position' => $position,
            'branch_id' => $admin ? null : ($branchId ?? $this->branch->id),
            'department_id' => $deptId,
        ]);

        foreach ($modules as $mod) {
            DB::table((new UserModule)->getTable())->insert([
                'user_id' => $user->id,
                'module' => $mod,
            ]);
        }

        return $user;
    }

    public function test_ppm_tables_exist_with_trnks_prefix_and_cascade_relations(): void
    {
        $this->assertTrue(Schema::hasTable('trnks_repair_requests'));
        $this->assertTrue(Schema::hasTable('trnks_repair_request_technicians'));
        $this->assertTrue(Schema::hasTable('trnks_repair_request_parts'));

        $requester = $this->makeUser(['ppm_request'], false, $this->branch->id, $this->dept->id, 'Operator');

        $ppm = RepairRequest::create([
            'branch_id' => $this->branch->id,
            'department_id' => $this->dept->id,
            'section_name' => $this->dept->name,
            'location_id' => $this->loc->id,
            'sub_section_name' => $this->loc->name,
            'machine_id' => $this->machine->id,
            'machine_name' => $this->machine->name,
            'machine_code' => $this->machine->code,
            'broken_at' => now(),
            'urgency' => RepairRequest::URGENCY_NORMAL,
            'damage_description' => 'Wire macet',
            'requested_by' => $requester->id,
            'requested_by_name' => $requester->name,
            'requested_at' => now(),
        ]);

        $tech = $ppm->technicians()->create(['technician_name' => 'Teknisi A', 'sort_order' => 0]);
        $part = $ppm->parts()->create(['part_name' => 'Nozzle', 'quantity' => 2, 'unit' => 'pcs', 'sort_order' => 0]);

        $this->assertCount(1, $ppm->technicians);
        $this->assertCount(1, $ppm->parts);

        $ppm->delete();

        $this->assertDatabaseMissing('trnks_repair_request_technicians', ['id' => $tech->id]);
        $this->assertDatabaseMissing('trnks_repair_request_parts', ['id' => $part->id]);
    }

    public function test_full_ppm_three_section_workflow_with_six_signatures_and_pp_number_generation(): void
    {
        $pemohon = $this->makeUser(['ppm_request'], false, $this->branch->id, $this->dept->id, 'Operator Las');
        $kepalaFungsi = $this->makeUser(['ppm_function_head'], false, $this->branch->id, $this->dept->id, 'Kepala Fungsi Produksi');
        $maintenance = $this->makeUser(['ppm_maintenance'], false, $this->branch->id, null, 'Teknisi Maintenance');
        $kepalaMaintenance = $this->makeUser(['ppm_maintenance_head'], false, $this->branch->id, null, 'Kepala Maintenance');

        // 1. Pemohon mengajukan PPM (Section 1 + TTD 1)
        $resCreate = $this->actingAs($pemohon)->post(route('ppm.store'), [
            'machine_id' => $this->machine->id,
            'machine_name' => 'GMAW',
            'machine_code' => 'GMAW-003',
            'department_id' => $this->dept->id,
            'section_name' => 'Produksi',
            'location_id' => $this->loc->id,
            'sub_section_name' => 'Line 1 Body 4',
            'broken_date' => '2026-11-27',
            'broken_time' => '08:15',
            'urgency' => 'mendesak',
            'damage_description' => 'Wire feeder tersendat dan MCB sering trip saat beban tinggi.',
            'signature' => $this->validSignatureDataUrl(),
        ]);

        $ppm = RepairRequest::firstOrFail();
        $resCreate->assertRedirect(route('ppm.show', $ppm));
        $this->assertSame(RepairRequest::STATUS_WAITING_FUNCTION_HEAD, $ppm->status);
        $this->assertNull($ppm->pp_number);
        $this->assertNotNull($ppm->requested_signature_path);
        Storage::disk('local')->assertExists($ppm->requested_signature_path);

        // 2. Kepala Fungsi mengetahui (TTD 2)
        $this->actingAs($kepalaFungsi)
            ->post(route('ppm.know', $ppm), [
                'decision' => 'approved',
                'signature' => $this->validSignatureDataUrl(),
            ])
            ->assertRedirect(route('ppm.show', $ppm));

        $ppm->refresh();
        $this->assertSame(RepairRequest::STATUS_WAITING_MAINTENANCE, $ppm->status);
        $this->assertSame($kepalaFungsi->id, $ppm->known_by);
        Storage::disk('local')->assertExists($ppm->known_signature_path);

        // 3. Maintenance menerima PPM & auto-generate NO. P/P (TTD 3)
        $this->actingAs($maintenance)
            ->post(route('ppm.receive', $ppm), [
                'received_date' => '2026-11-27',
                'received_time' => '09:00',
                'signature' => $this->validSignatureDataUrl(),
            ])
            ->assertRedirect(route('ppm.show', $ppm));

        $ppm->refresh();
        $this->assertSame(RepairRequest::STATUS_IN_PROGRESS, $ppm->status);
        $this->assertSame('001/PP/XI/2026', $ppm->pp_number);
        $this->assertSame(1, $ppm->pp_sequence);
        Storage::disk('local')->assertExists($ppm->received_signature_path);

        // Pastikan PPM ke-2 di bulan yang sama increment ke 002/PP/XI/2026
        $ppm2 = RepairRequest::create([
            'branch_id' => $this->branch->id,
            'status' => RepairRequest::STATUS_WAITING_MAINTENANCE,
            'department_id' => $this->dept->id,
            'section_name' => 'Produksi',
            'machine_name' => 'GMAW',
            'machine_code' => 'GMAW-004',
            'broken_at' => '2026-11-27 09:30:00',
            'urgency' => 'normal',
            'damage_description' => 'Kabel ground kendur',
            'requested_by' => $pemohon->id,
            'requested_by_name' => $pemohon->name,
            'requested_at' => now(),
        ]);
        $this->actingAs($maintenance)
            ->post(route('ppm.receive', $ppm2), [
                'received_date' => '2026-11-27',
                'received_time' => '10:00',
                'signature' => $this->validSignatureDataUrl(),
            ])
            ->assertRedirect();
        $this->assertSame('002/PP/XI/2026', $ppm2->fresh()->pp_number);

        // 4. Maintenance mencatat 4 petugas perbaikan, tindakan perbaikan, & 2 spare part
        $this->actingAs($maintenance)
            ->post(route('ppm.work', $ppm), [
                'repair_action' => 'Penggantian motor wire feeder, pengecekan panel MCB, dan kalibrasi arus las.',
                'technicians' => [
                    ['technician_name' => $maintenance->name, 'role_note' => 'Lead Teknisi'],
                    ['technician_name' => 'Andi Wijaya', 'role_note' => 'Elektrikal'],
                    ['technician_name' => 'Budi Santoso', 'role_note' => 'Mekanikal'],
                    ['technician_name' => 'Cahyo Pratama', 'role_note' => 'Helper'],
                ],
                'parts' => [
                    [
                        'part_name' => 'Wire Feeder Motor',
                        'specification' => '24V DC',
                        'quantity' => 1,
                        'unit' => 'unit',
                        'notes' => 'Ambil stok gudang',
                    ],
                    [
                        'part_name' => 'MCB 3 Phase 32A',
                        'specification' => 'Schneider',
                        'quantity' => 1,
                        'unit' => 'pcs',
                        'notes' => 'Penggantian pengaman',
                    ],
                ],
            ])
            ->assertRedirect(route('ppm.show', $ppm));

        $ppm->refresh();
        $this->assertCount(4, $ppm->technicians);
        $this->assertCount(2, $ppm->parts);
        $this->assertSame($this->component->id, $ppm->parts->first()->component_id);

        // 5. Maintenance melaporkan selesai + 2 Pertimbangan Kerusakan Yes/No + TTD 4
        $this->actingAs($maintenance)
            ->post(route('ppm.report', $ppm), [
                'finished_date' => '2026-11-27',
                'finished_time' => '13:30',
                'add_to_checklist' => '1',
                'add_to_checklist_note' => 'Frekuensi kerusakan 3x dalam 2 bulan, wajib cek torsi wire feeder harian.',
                'provide_sparepart' => '1',
                'provide_sparepart_note' => 'Downtime 4 jam lebih mahal dibanding harga motor cadangan.',
                'signature' => $this->validSignatureDataUrl(),
            ])
            ->assertRedirect(route('ppm.show', $ppm));

        $ppm->refresh();
        $this->assertSame(RepairRequest::STATUS_WAITING_MAINTENANCE_HEAD, $ppm->status);
        $this->assertTrue($ppm->add_to_checklist);
        $this->assertTrue($ppm->provide_sparepart);
        Storage::disk('local')->assertExists($ppm->reported_signature_path);

        // 6. Kepala Maintenance menyetujui (TTD 5)
        $this->actingAs($kepalaMaintenance)
            ->post(route('ppm.approve', $ppm), [
                'signature' => $this->validSignatureDataUrl(),
            ])
            ->assertRedirect(route('ppm.show', $ppm));

        $ppm->refresh();
        $this->assertSame(RepairRequest::STATUS_WAITING_HANDOVER, $ppm->status);
        Storage::disk('local')->assertExists($ppm->approved_signature_path);

        // 7. Pemohon melakukan Serah Terima (TTD 6)
        $this->actingAs($pemohon)
            ->post(route('ppm.handover', $ppm), [
                'handover_date' => '2026-11-27',
                'handover_time' => '14:00',
                'handover_notes' => 'Mesin sudah dicoba las dan berjalan lancar.',
                'signature' => $this->validSignatureDataUrl(),
            ])
            ->assertRedirect(route('ppm.show', $ppm));

        $ppm->refresh();
        $this->assertSame(RepairRequest::STATUS_COMPLETED, $ppm->status);
        Storage::disk('local')->assertExists($ppm->handover_signature_path);

        // 8. Semua 6 endpoint TTD dapat diakses oleh Maintenance / Kepala Maintenance
        foreach (array_keys(RepairRequest::SIGNATURE_SLOTS) as $slot) {
            $this->actingAs($maintenance)
                ->get(route('ppm.signature', [$ppm, $slot]))
                ->assertOk()
                ->assertHeader('Content-Type', 'image/png');
        }

        // Audit trail lengkap tercatat di trnks_activity_logs
        $actions = ActivityLog::where('subject_type', 'trnks_repair_requests')
            ->where('subject_id', $ppm->id)
            ->pluck('action')
            ->all();
        $this->assertEquals([
            'ppm_created',
            'ppm_known',
            'ppm_received',
            'ppm_work_updated',
            'ppm_reported',
            'ppm_approved',
            'ppm_completed',
        ], $actions);
    }

    public function test_section_two_is_hidden_from_requester_and_function_head_but_section_three_is_visible_to_both(): void
    {
        $pemohon = $this->makeUser(['ppm_request'], false, $this->branch->id, $this->dept->id, 'Operator');
        $kepalaFungsi = $this->makeUser(['ppm_function_head'], false, $this->branch->id, $this->dept->id, 'Kepala Fungsi');
        $maintenance = $this->makeUser(['ppm_maintenance'], false, $this->branch->id, null, 'Teknisi');
        $kepalaMaintenance = $this->makeUser(['ppm_maintenance_head'], false, $this->branch->id, null, 'Kepala Maintenance');

        // Jalankan alur hingga waiting_handover
        $this->actingAs($pemohon)->post(route('ppm.store'), [
            'machine_id' => $this->machine->id,
            'machine_name' => 'GMAW',
            'machine_code' => 'GMAW-003',
            'department_id' => $this->dept->id,
            'section_name' => 'Produksi',
            'location_id' => $this->loc->id,
            'sub_section_name' => 'Line 1 Body 4',
            'broken_date' => '2026-11-27',
            'broken_time' => '08:00',
            'urgency' => 'normal',
            'damage_description' => 'Kerusakan panel kontrol utama',
            'signature' => $this->validSignatureDataUrl(),
        ]);
        $ppm = RepairRequest::firstOrFail();

        $this->actingAs($kepalaFungsi)->post(route('ppm.know', $ppm), [
            'decision' => 'approved',
            'signature' => $this->validSignatureDataUrl(),
        ]);
        $this->actingAs($maintenance)->post(route('ppm.receive', $ppm), [
            'received_date' => '2026-11-27',
            'received_time' => '08:30',
            'signature' => $this->validSignatureDataUrl(),
        ]);
        $this->actingAs($maintenance)->post(route('ppm.work', $ppm), [
            'repair_action' => 'RAHASIA-INTERNAL-TINDAKAN-PANEL-PCB',
            'technicians' => [['technician_name' => 'TEKNISI-INTERNAL-XYZ']],
            'parts' => [['part_name' => 'SPAREPART-INTERNAL-999', 'quantity' => 1, 'unit' => 'pcs']],
        ]);
        $this->actingAs($maintenance)->post(route('ppm.report', $ppm), [
            'finished_date' => '2026-11-27',
            'finished_time' => '11:00',
            'add_to_checklist' => '1',
            'add_to_checklist_note' => 'Perlu masuk checklist bulanan',
            'provide_sparepart' => '0',
            'provide_sparepart_note' => 'Harga terlalu tinggi untuk stok',
            'signature' => $this->validSignatureDataUrl(),
        ]);
        $this->actingAs($kepalaMaintenance)->post(route('ppm.approve', $ppm), [
            'signature' => $this->validSignatureDataUrl(),
        ]);

        // Pemohon & Kepala Fungsi: melihat Section 1 & Section 3 (3A & 3B), TIDAK melihat Section 2
        foreach ([$pemohon, $kepalaFungsi] as $requesterSide) {
            $detailRes = $this->actingAs($requesterSide)->get(route('ppm.show', $ppm));
            $detailRes->assertOk();
            $detailRes->assertSee('Kerusakan panel kontrol utama');
            $detailRes->assertSee('Serah Terima Hasil Perbaikan');
            $detailRes->assertSee('Perlu masuk checklist bulanan');
            $detailRes->assertSee('Harga terlalu tinggi untuk stok');
            $detailRes->assertDontSee('Penanganan Maintenance');
            $detailRes->assertDontSee('RAHASIA-INTERNAL-TINDAKAN-PANEL-PCB');
            $detailRes->assertDontSee('TEKNISI-INTERNAL-XYZ');
            $detailRes->assertDontSee('SPAREPART-INTERNAL-999');

            // Print view juga menyembunyikan Section 2 bagi pihak Pemohon
            $printRes = $this->actingAs($requesterSide)->get(route('ppm.print', $ppm));
            $printRes->assertOk();
            $printRes->assertSee('3. Serah Terima');
            $printRes->assertDontSee('RAHASIA-INTERNAL-TINDAKAN-PANEL-PCB');
            $printRes->assertDontSee('SPAREPART-INTERNAL-999');

            // TTD 3 (received) dilarang (403), sedangkan TTD 4 (reported) & TTD 5 (approved) di Section 3A boleh dilihat (200)
            $this->actingAs($requesterSide)->get(route('ppm.signature', [$ppm, 'received']))->assertForbidden();
            $this->actingAs($requesterSide)->get(route('ppm.signature', [$ppm, 'reported']))->assertOk();
            $this->actingAs($requesterSide)->get(route('ppm.signature', [$ppm, 'approved']))->assertOk();
        }

        // Maintenance & Kepala Maintenance: melihat Section 1 (read-only), Section 2 lengkap, & Section 3 lengkap
        foreach ([$maintenance, $kepalaMaintenance] as $maintSide) {
            $maintDetail = $this->actingAs($maintSide)->get(route('ppm.show', $ppm));
            $maintDetail->assertOk();
            $maintDetail->assertSee('Kerusakan panel kontrol utama');
            $maintDetail->assertSee('Penanganan Maintenance');
            $maintDetail->assertSee('RAHASIA-INTERNAL-TINDAKAN-PANEL-PCB');
            $maintDetail->assertSee('TEKNISI-INTERNAL-XYZ');
            $maintDetail->assertSee('SPAREPART-INTERNAL-999');
            $maintDetail->assertSee('Serah Terima Hasil Perbaikan');

            $maintPrint = $this->actingAs($maintSide)->get(route('ppm.print', $ppm));
            $maintPrint->assertOk();
            $maintPrint->assertSee('2. Maintenance');
            $maintPrint->assertSee('RAHASIA-INTERNAL-TINDAKAN-PANEL-PCB');
            $maintPrint->assertSee('SPAREPART-INTERNAL-999');
        }

        // Maintenance tidak boleh menandatangani Serah Terima Pemohon
        $this->actingAs($maintenance)->post(route('ppm.handover', $ppm), [
            'handover_date' => '2026-11-27',
            'handover_time' => '12:00',
            'signature' => $this->validSignatureDataUrl(),
        ])->assertForbidden();
    }

    public function test_manual_unlisted_tool_submission_and_function_head_rejection(): void
    {
        $pemohon = $this->makeUser(['ppm_request'], false, $this->branch->id, $this->dept->id, 'Operator');
        $kepalaFungsi = $this->makeUser(['ppm_function_head'], false, $this->branch->id, $this->dept->id, 'Kepala Fungsi');
        $maintenance = $this->makeUser(['ppm_maintenance'], false, $this->branch->id, null, 'Teknisi');

        // Input alat manual yang belum terdaftar di Master Mesin
        $this->actingAs($pemohon)->post(route('ppm.store'), [
            'machine_id' => null,
            'machine_name' => 'Gerinda Tangan Portable',
            'machine_code' => 'TOOL-MANUAL-07',
            'department_id' => $this->dept->id,
            'section_name' => 'Produksi',
            'sub_section_name' => 'Sub Finishing',
            'broken_date' => '2026-11-27',
            'broken_time' => '10:00',
            'urgency' => 'normal',
            'damage_description' => 'Saklar on/off patah',
            'signature' => $this->validSignatureDataUrl(),
        ])->assertRedirect();

        $ppm = RepairRequest::firstOrFail();
        $this->assertNull($ppm->machine_id);
        $this->assertSame('TOOL-MANUAL-07', $ppm->machine_code);

        // Kepala Fungsi menolak tanpa perlu gambar tanda tangan
        $this->actingAs($kepalaFungsi)->post(route('ppm.know', $ppm), [
            'decision' => 'rejected',
            'rejection_reason' => 'Alat diganti unit baru dari stok toolroom, tidak perlu perbaikan.',
        ])->assertRedirect();

        $ppm->refresh();
        $this->assertSame(RepairRequest::STATUS_REJECTED, $ppm->status);
        $this->assertStringContainsString('toolroom', $ppm->rejection_reason);

        // Maintenance tidak boleh menerima PPM yang sudah ditolak (409 Conflict)
        $this->actingAs($maintenance)->post(route('ppm.receive', $ppm), [
            'received_date' => '2026-11-27',
            'received_time' => '11:00',
            'signature' => $this->validSignatureDataUrl(),
        ])->assertStatus(409);
    }

    public function test_authorization_state_guards_branch_isolation_and_invalid_signature_rejection(): void
    {
        $noAccess = $this->makeUser(['monitoring'], false, $this->branch->id, $this->dept->id, 'Viewer');
        $pemohon = $this->makeUser(['ppm_request'], false, $this->branch->id, $this->dept->id, 'Operator');
        $otherDept = Department::create(['name' => 'Finishing', 'branch_id' => $this->branch->id, 'active' => true]);
        $otherDeptPemohon = $this->makeUser(['ppm_request'], false, $this->branch->id, $otherDept->id, 'Operator Lain');
        $maintenance = $this->makeUser(['ppm_maintenance'], false, $this->branch->id, null, 'Teknisi');

        $otherBranch = Branch::create(['name' => 'Cabang Lain']);
        $foreignMaintenance = $this->makeUser(['ppm_maintenance'], false, $otherBranch->id, null, 'Teknisi Cabang Lain');

        // Tanpa modul PPM -> 403
        $this->actingAs($noAccess)->get(route('ppm.index'))->assertForbidden();
        $this->actingAs($noAccess)->get(route('ppm.create'))->assertForbidden();

        // Payload tanda tangan non-PNG ditolak
        $this->actingAs($pemohon)->post(route('ppm.store'), [
            'machine_name' => 'GMAW',
            'machine_code' => 'GMAW-003',
            'department_id' => $this->dept->id,
            'section_name' => 'Produksi',
            'broken_date' => '2026-11-27',
            'broken_time' => '08:00',
            'urgency' => 'normal',
            'damage_description' => 'Tes tanda tangan palsu',
            'signature' => 'data:image/png;base64,'.base64_encode('NOT_A_REAL_PNG_FILE_CONTENT_AT_ALL_0000000000000000000000000000000000'),
        ])->assertSessionHasErrors('signature');

        // Buat PPM valid
        $this->actingAs($pemohon)->post(route('ppm.store'), [
            'machine_id' => $this->machine->id,
            'machine_name' => 'GMAW',
            'machine_code' => 'GMAW-003',
            'department_id' => $this->dept->id,
            'section_name' => 'Produksi',
            'broken_date' => '2026-11-27',
            'broken_time' => '08:00',
            'urgency' => 'mendesak',
            'damage_description' => 'Motor bergetar keras',
            'signature' => $this->validSignatureDataUrl(),
        ])->assertRedirect();

        $ppm = RepairRequest::firstOrFail();

        // Loncat tahap: Maintenance mencoba terima sebelum Kepala Fungsi menyetujui -> 409
        $this->actingAs($maintenance)->post(route('ppm.receive', $ppm), [
            'received_date' => '2026-11-27',
            'received_time' => '09:00',
            'signature' => $this->validSignatureDataUrl(),
        ])->assertStatus(409);

        // Isolasi departemen untuk Pemohon lain -> 403
        $this->actingAs($otherDeptPemohon)->get(route('ppm.show', $ppm))->assertForbidden();

        // Isolasi cabang (BranchPolicy) -> 404
        $this->actingAs($foreignMaintenance)->get(route('ppm.show', $ppm))->assertNotFound();
        $this->actingAs($foreignMaintenance)->get(route('ppm.print', $ppm))->assertNotFound();
        $this->actingAs($foreignMaintenance)->get(route('ppm.signature', [$ppm, 'requested']))->assertNotFound();
    }

    public function test_qr_lookup_endpoint_and_index_filters_and_machine_history(): void
    {
        $admin = $this->makeUser([], true, null, $this->dept->id, 'Administrator');

        // QR 3-segmen lookup berhasil mengembalikan detail mesin, seksi & sub seksi
        $this->actingAs($admin)
            ->postJson(route('ppm.lookup-machine'), ['code' => 'GMAW / GMAW-003 / PRD Maintenance - GMAW'])
            ->assertOk()
            ->assertJson([
                'id' => $this->machine->id,
                'name' => 'GMAW',
                'code' => 'GMAW-003',
                'department_id' => $this->dept->id,
                'department_name' => 'Produksi',
                'location_id' => $this->loc->id,
                'location_name' => 'Line 1 Body 4',
            ]);

        // Resilient lookup dengan segmen 3 fallback "..."
        $this->actingAs($admin)
            ->postJson(route('ppm.lookup-machine'), ['code' => 'GMAW / GMAW-003 / ...'])
            ->assertOk()
            ->assertJson(['code' => 'GMAW-003']);

        // Buat 2 PPM (mendesak & normal)
        $this->actingAs($admin)->post(route('ppm.store'), [
            'machine_id' => $this->machine->id,
            'machine_name' => 'GMAW',
            'machine_code' => 'GMAW-003',
            'department_id' => $this->dept->id,
            'section_name' => 'Produksi',
            'broken_date' => '2026-11-27',
            'broken_time' => '08:00',
            'urgency' => 'mendesak',
            'damage_description' => 'Kerusakan urgent GMAW',
            'signature' => $this->validSignatureDataUrl(),
        ]);

        $this->actingAs($admin)->post(route('ppm.store'), [
            'machine_name' => 'Kompresor Angin',
            'machine_code' => 'KMP-01',
            'department_id' => $this->dept->id,
            'section_name' => 'Produksi',
            'broken_date' => '2026-11-27',
            'broken_time' => '09:00',
            'urgency' => 'normal',
            'damage_description' => 'Filter udara kotor',
            'signature' => $this->validSignatureDataUrl(),
        ]);

        // Filter urgensi mendesak
        $this->actingAs($admin)
            ->get(route('ppm.index', ['urgency' => 'mendesak']))
            ->assertOk()
            ->assertSee('GMAW-003')
            ->assertDontSee('KMP-01');

        // Halaman detail mesin menampilkan riwayat PPM
        $this->actingAs($admin)
            ->get(route('machines.show', $this->machine))
            ->assertOk()
            ->assertSee('Riwayat Permohonan Perbaikan (PPM)')
            ->assertSee('Buat Permohonan Perbaikan (PPM)');
    }

    public function test_compact_ui_signature_toggle_inline_pad_and_dual_print_formats_with_qr(): void
    {
        $pemohon = $this->makeUser(['ppm_request'], false, $this->branch->id, $this->dept->id, 'Operator');
        $kepalaFungsi = $this->makeUser(['ppm_function_head'], false, $this->branch->id, $this->dept->id, 'Kepala Fungsi');
        $maintenance = $this->makeUser(['ppm_maintenance'], false, $this->branch->id, null, 'Teknisi');
        $otherBranch = Branch::create(['name' => 'Cabang Eksternal']);
        $foreignMaint = $this->makeUser(['ppm_maintenance'], false, $otherBranch->id, null, 'Teknisi Lain');

        // Form create memakai kanvas TTD inline langsung tanpa popup
        $this->actingAs($pemohon)
            ->get(route('ppm.create'))
            ->assertOk()
            ->assertSee('signature-canvas', false)
            ->assertDontSee('Buka Papan TTD')
            ->assertDontSee('—');

        // Buat PPM + proses hingga dikerjakan Maintenance
        $this->actingAs($pemohon)->post(route('ppm.store'), [
            'machine_id' => $this->machine->id,
            'machine_name' => 'GMAW',
            'machine_code' => 'GMAW-003',
            'department_id' => $this->dept->id,
            'section_name' => 'Produksi',
            'location_id' => $this->loc->id,
            'sub_section_name' => 'Line 1 Body 4',
            'broken_date' => '2026-11-27',
            'broken_time' => '08:00',
            'urgency' => 'mendesak',
            'damage_description' => 'Trafo las panas berlebih',
            'signature' => $this->validSignatureDataUrl(),
        ])->assertRedirect();

        $ppm = RepairRequest::firstOrFail();

        // Kepala Fungsi melihat kanvas TTD inline & TTD pemohon tersembunyi di balik Lihat TTD
        $this->actingAs($kepalaFungsi)
            ->get(route('ppm.show', $ppm))
            ->assertOk()
            ->assertSee('signature-canvas', false)
            ->assertDontSee('Buka Papan TTD')
            ->assertSee('Lihat TTD')
            ->assertSee('Lihat Semua TTD (1)')
            ->assertSee('data-sig-panel hidden', false)
            ->assertSee('Cetak Ringkas (1/2 A4)')
            ->assertSee('Cetak Lengkap (A4)')
            ->assertDontSee('—');

        $this->actingAs($kepalaFungsi)->post(route('ppm.know', $ppm), [
            'decision' => 'approved',
            'signature' => $this->validSignatureDataUrl(),
        ])->assertRedirect();

        $this->actingAs($maintenance)->post(route('ppm.receive', $ppm), [
            'received_date' => '2026-11-27',
            'received_time' => '08:45',
            'signature' => $this->validSignatureDataUrl(),
        ])->assertRedirect();

        $this->actingAs($maintenance)->post(route('ppm.work', $ppm), [
            'repair_action' => 'TINDAKAN-INTERNAL-GANTI-KIPAS-TRAFO',
            'technicians' => [['technician_name' => 'TEKNISI-RAHASIA-01', 'role_note' => 'Lead']],
            'parts' => [['part_name' => 'FAN-COOLING-INTERNAL', 'specification' => '220V', 'quantity' => 1, 'unit' => 'pcs']],
        ])->assertRedirect();

        // Maintenance melihat format cetak 1/2 A4 lengkap dengan QR menuju cetak A4 & detail Section 2
        $compactMaint = $this->actingAs($maintenance)->get(route('ppm.print-compact', $ppm));
        $compactMaint->assertOk()
            ->assertSee('ARSIP RAK MAINTENANCE (1/2 A4)')
            ->assertSee('<svg', false)
            ->assertSee(route('ppm.print', $ppm))
            ->assertSee('TINDAKAN-INTERNAL-GANTI-KIPAS-TRAFO')
            ->assertSee('TEKNISI-RAHASIA-01')
            ->assertSee('FAN-COOLING-INTERNAL')
            ->assertDontSee('—');

        // Format cetak A4 lama tetap utuh & menyediakan tautan ke Format Ringkas (1/2 A4)
        $this->actingAs($maintenance)
            ->get(route('ppm.print', $ppm))
            ->assertOk()
            ->assertSee('PERMOHONAN PERBAIKAN MESIN / ALAT (PPM)')
            ->assertSee('Format Ringkas (1/2 A4)')
            ->assertSee(route('ppm.print-compact', $ppm))
            ->assertDontSee('—');

        // Pemohon melihat format cetak 1/2 A4 dengan QR tetapi Section 2 tetap tersembunyi
        $compactRequester = $this->actingAs($pemohon)->get(route('ppm.print-compact', $ppm));
        $compactRequester->assertOk()
            ->assertSee('<svg', false)
            ->assertSee(route('ppm.print', $ppm))
            ->assertSee('Trafo las panas berlebih')
            ->assertDontSee('TINDAKAN-INTERNAL-GANTI-KIPAS-TRAFO')
            ->assertDontSee('TEKNISI-RAHASIA-01')
            ->assertDontSee('FAN-COOLING-INTERNAL')
            ->assertDontSee('3. Diterima MTC');

        // Branch isolation berlaku untuk print-compact (404 untuk cabang lain)
        $this->actingAs($foreignMaint)
            ->get(route('ppm.print-compact', $ppm))
            ->assertNotFound();
    }
}
