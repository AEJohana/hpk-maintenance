<?php

namespace Tests\Feature;

use App\Models\AccessRole;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Location;
use App\Models\Machine;
use App\Models\PmExcelTemplate;
use App\Models\PmForm;
use App\Models\PmReport;
use App\Models\User;
use App\Models\UserModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;
use ZipArchive;

class PreventiveMaintenanceTest extends TestCase
{
    use RefreshDatabase;

    private int $branchId;

    private User $tech;

    private User $examiner;

    private User $approver;

    private User $exporter;

    private User $admin;

    private User $noPmUser;

    private Machine $bandsaw;

    private Machine $bandsaw98;

    private PmForm $formBandsaw;

    private PmForm $formBandsaw98;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['pm.soffice_path' => '']); // Uji mode fallback Excel deterministik di CI/dev

        $this->branchId = Branch::first()->id;
        $dept = Department::create(['name' => 'Maintenance', 'branch_id' => $this->branchId]);
        $loc = Location::create(['name' => 'Workshop Cutting', 'area' => 'Gedung A', 'branch_id' => $this->branchId]);

        $this->tech = $this->makeUser('pm_tech', ['pm_input'], $dept->id);
        $this->examiner = $this->makeUser('pm_examiner', ['pm_examine'], $dept->id);
        $this->approver = $this->makeUser('pm_approver', ['pm_approve'], $dept->id);
        $this->exporter = $this->makeUser('pm_exporter', ['pm_export'], $dept->id);
        $this->noPmUser = $this->makeUser('daily_only', ['monitoring'], $dept->id);
        $this->admin = $this->makeUser('pm_admin', [], $dept->id, true);

        $this->bandsaw = Machine::create([
            'branch_id' => $this->branchId,
            'code' => 'BS-01',
            'name' => 'Band Saw',
            'brand' => 'Amada',
            'qr_value' => 'Band Saw / BS-01 / Maintenance - Bandsaw',
            'department_id' => $dept->id,
            'location_id' => $loc->id,
            'active' => true,
        ]);

        $this->bandsaw98 = Machine::create([
            'branch_id' => $this->branchId,
            'code' => 'BS98-01',
            'name' => 'Band Saw 98"',
            'brand' => 'Everising',
            'qr_value' => 'Band Saw 98" / BS98-01 / Prd Maintenance - Bandsaw',
            'department_id' => $dept->id,
            'location_id' => $loc->id,
            'active' => true,
        ]);

        $this->formBandsaw = PmForm::create([
            'branch_id' => $this->branchId,
            'code' => 'PM-BS',
            'name' => 'Maintenance - Bandsaw',
            'supported_periods' => ['1_bulan', '3_bulan'],
            'schema' => [
                ['label' => 'Cek Mata Gergaji', 'type' => 'condition', 'required' => true, 'period_scopes' => []],
            ],
            'active' => true,
        ]);

        $this->formBandsaw98 = PmForm::create([
            'branch_id' => $this->branchId,
            'code' => 'PM-BS98',
            'name' => 'Maintenance - Bandsaw 98"',
            'supported_periods' => ['1_bulan', '3_bulan', '6_bulan'],
            'schema' => [
                ['section' => 'Hidrolik', 'label' => 'Tekanan Oli', 'type' => 'number', 'unit' => 'bar', 'required' => true, 'period_scopes' => ['1_bulan', '3_bulan']],
                ['section' => 'Umum', 'label' => 'Kebersihan Filter', 'type' => 'condition', 'required' => true, 'period_scopes' => []],
                ['section' => 'Overhaul', 'label' => 'Ganti Oli Gearbox', 'type' => 'condition', 'required' => true, 'period_scopes' => ['6_bulan']],
            ],
            'active' => true,
        ]);

        // Pemetaan eksplisit mencegah bug salah form (Bandsaw 98 -> Form Bandsaw)
        $this->formBandsaw->machines()->attach($this->bandsaw->id, ['active' => true]);
        $this->formBandsaw98->machines()->attach($this->bandsaw98->id, ['active' => true]);

        $this->seedExcelTemplate($this->formBandsaw98, '1_bulan');
    }

    private function makeUser(string $username, array $modules, int $deptId, bool $isAdmin = false): User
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
            'department_id' => $deptId,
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

    private function seedExcelTemplate(PmForm $form, string $period): PmExcelTemplate
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setCellValue('A1', 'LAPORAN PM');
        $sheet->setCellValue('B2', '[nama_mesin]');
        $sheet->setCellValue('B3', '[no_mesin]');
        $sheet->setCellValue('B4', '[Tekanan Oli]');
        $sheet->setCellValue('B5', '[Kebersihan Filter]');
        $sheet->setCellValue('B6', '[Diperiksa Oleh]');
        $sheet->setCellValue('B7', '[Disetujui Oleh]');
        $sheet->setCellValue('C6', '[ttd_pemeriksa]');
        $sheet->setCellValue('C7', '[ttd_penyetuju]');

        $rel = "pm-templates/{$form->id}/{$period}_v1.xlsx";
        $abs = Storage::disk('local')->path($rel);
        @mkdir(dirname($abs), 0775, true);
        IOFactory::createWriter($spreadsheet, 'Xlsx')->save($abs);

        return PmExcelTemplate::create([
            'branch_id' => $this->branchId,
            'pm_form_id' => $form->id,
            'period' => $period,
            'name' => 'Lembar / 1 Bulan / Bandsaw 98"',
            'version' => 1,
            'file_path' => $rel,
            'original_filename' => 'lembar_bs98_1b.xlsx',
            'detected_tags' => ['nama_mesin', 'no_mesin', 'Tekanan Oli', 'Kebersihan Filter'],
            'tag_validation' => ['system_tags' => ['nama_mesin', 'no_mesin'], 'matched_fields' => [], 'unmatched' => []],
            'active' => true,
            'uploaded_by' => $this->admin->id,
        ]);
    }

    public function test_rbac_blocks_users_without_pm_modules(): void
    {
        $this->actingAs($this->noPmUser)->get(route('pm.index'))->assertForbidden();
        $this->actingAs($this->noPmUser)->get(route('pm.scan'))->assertForbidden();
        $this->actingAs($this->tech)->get(route('pm.forms.index'))->assertForbidden();
        $this->actingAs($this->tech)->get(route('pm.templates.index'))->assertForbidden();
    }

    public function test_scan_is_qr_only_and_bandsaw98_resolves_to_bandsaw98_form(): void
    {
        // Input manual / tanpa lookup=qr wajib ditolak
        $this->actingAs($this->tech)
            ->post(route('pm.scan.resolve'), ['code' => 'BS98-01', 'lookup' => 'manual'])
            ->assertSessionHasErrors('lookup');

        // Pembuatan draft langsung tanpa sesi QR scan ditolak
        $this->actingAs($this->tech)
            ->post(route('pm.store'), [
                'machine_id' => $this->bandsaw98->id,
                'pm_form_id' => $this->formBandsaw98->id,
                'period' => '1_bulan',
                'inspection_date' => '2026-12-24',
            ])
            ->assertRedirect(route('pm.scan'))
            ->assertSessionHasErrors('code');

        // Scan QR Band Saw 98" (meski segmen 3 lama tertulis "Prd Maintenance - Bandsaw") tetap membuka Form Bandsaw 98"!
        $this->actingAs($this->tech)
            ->post(route('pm.scan.resolve'), [
                'code' => 'Band Saw 98" / BS98-01 / Prd Maintenance - Bandsaw',
                'lookup' => 'qr',
            ])
            ->assertRedirect(route('pm.scan'))
            ->assertSessionHas('pm_scanned_machine');

        $scanned = session('pm_scanned_machine');
        $this->assertSame($this->bandsaw98->id, $scanned['machine_id']);
        $this->assertSame([$this->formBandsaw98->id], $scanned['form_ids']);
    }

    public function test_full_pm_lifecycle_with_mandatory_canvas_signatures_and_batch_zip(): void
    {
        // 1. Scan QR -> buat draft periode 1_bulan
        $this->actingAs($this->tech)
            ->post(route('pm.scan.resolve'), ['code' => $this->bandsaw98->qr_value, 'lookup' => 'qr'])
            ->assertRedirect(route('pm.scan'));

        $this->actingAs($this->tech)
            ->post(route('pm.store'), [
                'machine_id' => $this->bandsaw98->id,
                'pm_form_id' => $this->formBandsaw98->id,
                'period' => '1_bulan',
                'inspection_date' => '2026-12-24',
            ])
            ->assertRedirect();

        $report = PmReport::firstOrFail();
        $this->assertSame(PmReport::STATUS_DRAFT, $report->status);

        // Pastikan item khusus 6_bulan ("Ganti Oli Gearbox") tidak masuk ke snapshot 1_bulan
        $snapshotLabels = array_column($report->form_snapshot['fields'], 'label');
        $this->assertContains('Tekanan Oli', $snapshotLabels);
        $this->assertContains('Kebersihan Filter', $snapshotLabels);
        $this->assertNotContains('Ganti Oli Gearbox', $snapshotLabels);

        // 2. Submit jawaban
        $this->actingAs($this->tech)
            ->post(route('pm.save', $report), [
                'action' => 'submit',
                'answers' => [
                    'tekanan_oli' => ['value' => '45', 'note' => 'Normal'],
                    'kebersihan_filter' => ['value' => 'OK', 'note' => 'Bersih'],
                ],
                'notes' => 'Mesin berjalan lancar.',
            ])
            ->assertRedirect(route('pm.show', $report));

        $report->refresh();
        $this->assertSame(PmReport::STATUS_WAITING_EXAMINATION, $report->status);

        // Teknisi tidak boleh akses approve/examine
        $this->actingAs($this->tech)
            ->post(route('pm.examine', $report), ['decision' => 'pass', 'signature' => $this->sampleSignatureDataUrl()])
            ->assertForbidden();

        // 3. Pemeriksaan Tahap 1: WAJIB TTD kanvas saat pass
        $this->actingAs($this->examiner)
            ->post(route('pm.examine', $report), ['decision' => 'pass', 'note' => 'OK', 'signature' => ''])
            ->assertSessionHasErrors('signature');

        $this->actingAs($this->examiner)
            ->post(route('pm.examine', $report), [
                'decision' => 'pass',
                'note' => 'Data lengkap dan sesuai.',
                'signature' => $this->sampleSignatureDataUrl(),
            ])
            ->assertRedirect(route('pm.show', $report));

        $report->refresh();
        $this->assertSame(PmReport::STATUS_WAITING_APPROVAL, $report->status);
        $this->assertNotNull($report->examination_signature_path);
        $this->assertTrue(Storage::disk('local')->exists($report->examination_signature_path));

        // 4. Persetujuan Tahap 2: WAJIB TTD kanvas saat approve
        $this->actingAs($this->approver)
            ->post(route('pm.approve', $report), ['decision' => 'approve', 'signature' => ''])
            ->assertSessionHasErrors('signature');

        $this->actingAs($this->approver)
            ->post(route('pm.approve', $report), [
                'decision' => 'approve',
                'note' => 'Disetujui Kepala Maintenance.',
                'signature' => $this->sampleSignatureDataUrl(),
            ])
            ->assertRedirect(route('pm.show', $report));

        $report->refresh();
        $this->assertSame(PmReport::STATUS_APPROVED, $report->status);
        $this->assertSame(PmReport::OUTPUT_READY_XLSX, $report->output_status);
        $this->assertNotNull($report->final_xlsx_path);
        $this->assertTrue(Storage::disk('local')->exists($report->final_xlsx_path));

        // Verifikasi isi file Excel final yang sudah dikunci
        $loaded = IOFactory::load(Storage::disk('local')->path($report->final_xlsx_path));
        $ws = $loaded->getActiveSheet();
        $this->assertSame('Band Saw 98"', $ws->getCell('B2')->getValue());
        $this->assertSame('BS98-01', $ws->getCell('B3')->getValue());
        $this->assertSame('45 bar', $ws->getCell('B4')->getValue());
        $this->assertSame('OK', $ws->getCell('B5')->getValue());
        $this->assertSame('PM_EXAMINER', $ws->getCell('B6')->getValue());
        $this->assertSame('PM_APPROVER', $ws->getCell('B7')->getValue());
        $this->assertCount(2, $ws->getDrawingCollection());

        // 5. Download satuan & Batch ZIP menandai Sudah Print
        $this->actingAs($this->exporter)
            ->get(route('pm.download', [$report, 'xlsx']))
            ->assertOk();

        $report->refresh();
        $this->assertSame(1, $report->print_count);
        $this->assertNotNull($report->printed_at);

        $zipResp = $this->actingAs($this->exporter)
            ->post(route('pm.batch-zip'), ['report_ids' => [$report->id]]);
        $zipResp->assertOk();

        $zipFile = $zipResp->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipFile) === true);
        $this->assertSame(1, $zip->numFiles);
        $zip->close();

        $report->refresh();
        $this->assertSame(2, $report->print_count);
        $this->assertGreaterThanOrEqual(4, ActivityLog::where('subject_type', 'trnks_pm_reports')->where('subject_id', $report->id)->count());
    }

    public function test_rejected_report_stops_permanently_like_google_system(): void
    {
        $this->actingAs($this->tech)
            ->post(route('pm.scan.resolve'), ['code' => $this->bandsaw98->qr_value, 'lookup' => 'qr']);

        $this->actingAs($this->tech)
            ->post(route('pm.store'), [
                'machine_id' => $this->bandsaw98->id,
                'pm_form_id' => $this->formBandsaw98->id,
                'period' => '1_bulan',
                'inspection_date' => '2026-12-24',
            ]);

        $report = PmReport::firstOrFail();

        $this->actingAs($this->tech)
            ->post(route('pm.save', $report), [
                'action' => 'submit',
                'answers' => [
                    'tekanan_oli' => ['value' => '10', 'note' => ''],
                    'kebersihan_filter' => ['value' => 'OK', 'note' => ''],
                ],
            ]);

        // Tolak tanpa alasan gagal validasi
        $this->actingAs($this->examiner)
            ->post(route('pm.examine', $report), ['decision' => 'reject', 'note' => ''])
            ->assertSessionHasErrors('note');

        // Tolak dengan alasan -> status rejected_examination & berhenti permanen
        $this->actingAs($this->examiner)
            ->post(route('pm.examine', $report), ['decision' => 'reject', 'note' => 'Tekanan tidak masuk akal'])
            ->assertRedirect(route('pm.show', $report));

        $report->refresh();
        $this->assertSame(PmReport::STATUS_REJECTED_EXAMINATION, $report->status);
        $this->assertFalse($report->isEditable());

        // Tidak boleh diedit/submit ulang maupun diproses lanjut oleh approver
        $this->actingAs($this->tech)
            ->post(route('pm.save', $report), ['action' => 'submit', 'answers' => []])
            ->assertSessionHasErrors('status');

        $this->actingAs($this->approver)
            ->post(route('pm.approve', $report), ['decision' => 'approve', 'signature' => $this->sampleSignatureDataUrl()])
            ->assertSessionHasErrors('status');
    }
}
