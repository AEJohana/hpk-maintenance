<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Location;
use App\Models\Machine;
use App\Models\PmExcelTemplate;
use App\Models\PmForm;
use App\Models\PmReport;
use App\Models\User;
use App\Models\UserModule;
use App\Services\PmGmawTemplateBuilder;
use Database\Seeders\PmGmawTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class PmGmawTemplateTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Location $location;

    private Machine $gmaw;

    private User $technician;

    private User $examiner;

    private User $approver;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->branch = Branch::firstOrCreate(['name' => 'Cabang Utama']);
        $this->location = Location::create([
            'branch_id' => $this->branch->id,
            'name' => 'Line 1 Body 4',
            'area' => 'Pabrik Utama',
            'active' => true,
        ]);

        $this->gmaw = Machine::create([
            'branch_id' => $this->branch->id,
            'location_id' => $this->location->id,
            'code' => 'GMAW-003',
            'name' => 'GMAW',
            'brand' => 'Panasonic',
            'model' => 'YD - 350 KR2',
            'form_name' => PmGmawTemplateBuilder::FORM_NAME,
            'qr_value' => 'GMAW / GMAW-003 / PRD Maintenance - GMAW',
            'active' => true,
        ]);

        $this->technician = $this->makeUser('Wahyudi', 'wahyudi.mtc', ['pm_input']);
        $this->examiner = $this->makeUser('Hendro Pemeriksa', 'hendro.exam', ['pm_examine']);
        $this->approver = $this->makeUser('Slamet Kepala MTC', 'slamet.head', ['pm_approve', 'pm_export', 'pm_templates']);
    }

    private function makeUser(string $name, string $username, array $modules): User
    {
        $user = User::create([
            'name' => $name,
            'username' => $username,
            'password' => Hash::make('password1234'),
            'branch_id' => $this->branch->id,
            'location_id' => $this->location->id,
            'active' => true,
        ]);
        $user->syncLocations([$this->location->id]);
        foreach ($modules as $mod) {
            UserModule::create(['user_id' => $user->id, 'module' => $mod]);
        }

        return $user;
    }

    private function samplePngSignature(): string
    {
        $img = imagecreatetruecolor(160, 60);
        $white = imagecolorallocate($img, 255, 255, 255);
        $navy = imagecolorallocate($img, 15, 37, 68);
        imagefill($img, 0, 0, $white);
        imageline($img, 12, 35, 145, 22, $navy);
        ob_start();
        imagepng($img);
        $png = ob_get_clean();
        imagedestroy($img);

        return 'data:image/png;base64,'.base64_encode($png);
    }

    public function test_gmaw_seeder_is_idempotent_links_machines_and_has_zero_unmatched_tags(): void
    {
        $this->seed(PmGmawTemplateSeeder::class);
        // Jalankan ulang untuk memastikan idempotensi (tidak menggandakan form maupun template)
        $this->seed(PmGmawTemplateSeeder::class);

        $this->assertDatabaseCount(PmForm::class, 1);
        $this->assertDatabaseCount(PmExcelTemplate::class, 1);

        $form = PmForm::where('name', PmGmawTemplateBuilder::FORM_NAME)->firstOrFail();
        $this->assertSame(['3_bulan'], $form->supported_periods);
        $this->assertCount(21, $form->normalizedSchema());
        $this->assertTrue($form->machines()->where('mstrs_machines.id', $this->gmaw->id)->exists());

        $template = PmExcelTemplate::where('pm_form_id', $form->id)->where('active', true)->firstOrFail();
        $this->assertSame('3_bulan', $template->period);
        $this->assertSame(PmGmawTemplateBuilder::DOCUMENT_CODE, $template->document_code);
        $this->assertSame(1, $template->version);
        $this->assertTrue(Storage::disk('local')->exists($template->file_path));

        $validation = $template->tag_validation ?? [];
        $this->assertSame([], $validation['unmatched'] ?? null, 'Semua tag pada template GMAW harus valid tanpa unmatched tag.');
        $this->assertCount(13, $validation['system_tags'] ?? []);
        $this->assertCount(38, $validation['matched_fields'] ?? []);

        // Download template lewat halaman Template Excel harus berhasil
        $this->actingAs($this->approver)
            ->get(route('pm.templates.download', $template))
            ->assertOk();
    }

    public function test_gmaw_end_to_end_pm_lifecycle_populates_all_excel_cells_and_signatures(): void
    {
        $this->seed(PmGmawTemplateSeeder::class);
        $form = PmForm::where('name', PmGmawTemplateBuilder::FORM_NAME)->firstOrFail();

        try {
            // Waktu mulai pengisian: 24/12/2026 pukul 08:15 WIB
            Carbon::setTestNow(Carbon::create(2026, 12, 24, 8, 15, 0, 'Asia/Jakarta'));

            // 1. Scan QR mesin GMAW-003
            $this->actingAs($this->technician)
                ->post(route('pm.scan.resolve'), [
                    'lookup' => 'qr',
                    'code' => $this->gmaw->qr_value,
                ])
                ->assertRedirect(route('pm.scan'));

            // 2. Buat draft periode 3_bulan (meski ada spoofing inspection_date, server mengunci ke timestamp aktual)
            $this->actingAs($this->technician)
                ->post(route('pm.store'), [
                    'machine_id' => $this->gmaw->id,
                    'pm_form_id' => $form->id,
                    'period' => '3_bulan',
                    'inspection_date' => '2020-01-01',
                ])
                ->assertRedirect();

            $report = PmReport::firstOrFail();
            $this->assertSame('3_bulan', $report->period);
            $this->assertSame('2026-12-24', $report->inspection_date->format('Y-m-d'));

            // 3. Isi seluruh 21 item + catatan tindakan pada Fan & Submit pada pukul 08:45 WIB
            Carbon::setTestNow(Carbon::create(2026, 12, 24, 8, 45, 0, 'Asia/Jakarta'));

            $answers = [
                'kabel_power_kondisi' => ['value' => 'Baik', 'note' => ''],
                'kabel_power_clamping' => ['value' => 'Kencang', 'note' => ''],
                'kabel_stang_las_kondisi' => ['value' => 'Baik', 'note' => ''],
                'kabel_stang_las_clamping' => ['value' => 'Kencang', 'note' => ''],
                'kabel_masa_kondisi' => ['value' => 'Baik', 'note' => ''],
                'kabel_masa_clamping' => ['value' => 'Kencang', 'note' => ''],
                'power_switch' => ['value' => 'Fungsi', 'note' => ''],
                'selang_argon_mix' => ['value' => 'Baik', 'note' => ''],
                'stang_las' => ['value' => 'Baik', 'note' => ''],
                'arus_posisi' => ['value' => 'Datar', 'note' => ''],
                'arus_ampere' => ['value' => '175', 'note' => 'Normal dalam rentang 160-200'],
                'tegangan_posisi' => ['value' => 'Datar', 'note' => ''],
                'tegangan_volt' => ['value' => '24', 'note' => ''],
                'kondisi_kebersihan' => ['value' => 'OK', 'note' => ''],
                'kondisi_penampilan_body' => ['value' => 'OK', 'note' => ''],
                'kondisi_getaran_mesin' => ['value' => 'Halus', 'note' => ''],
                'kabel_feeder' => ['value' => 'OK', 'note' => ''],
                'regulator' => ['value' => 'Bersih', 'note' => ''],
                'fan' => ['value' => 'Tidak Berputar', 'note' => 'Ganti bearing fan'],
                'jadwal_blow' => ['value' => 'Setiap 1 bulan', 'note' => ''],
                'diterima_oleh' => ['value' => 'Dodi Firmansyah', 'note' => ''],
            ];

            $this->actingAs($this->technician)
                ->post(route('pm.save', $report), [
                    'action' => 'submit',
                    'answers' => $answers,
                    'notes' => 'Fan sudah diganti bearing dan berjalan normal.',
                ])
                ->assertRedirect(route('pm.show', $report));

            $this->assertSame(PmReport::STATUS_WAITING_EXAMINATION, $report->fresh()->status);

            // 4. Pemeriksaan Tahap 1 + TTD kanvas
            $this->actingAs($this->examiner)
                ->post(route('pm.examine', $report), [
                    'decision' => 'pass',
                    'note' => 'Hasil pengukuran sesuai standar.',
                    'signature' => $this->samplePngSignature(),
                ])
                ->assertRedirect(route('pm.show', $report));

            // 5. Persetujuan Tahap 2 + TTD kanvas -> generate final .xlsx
            $this->actingAs($this->approver)
                ->post(route('pm.approve', $report), [
                    'decision' => 'approve',
                    'note' => 'Disetujui.',
                    'signature' => $this->samplePngSignature(),
                ])
                ->assertRedirect(route('pm.show', $report));

            $report->refresh();
            $this->assertSame(PmReport::STATUS_APPROVED, $report->status);
            $this->assertTrue($report->hasFinalXlsx());

            // 6. Verifikasi isi sel & 2 gambar TTD pada berkas Excel final (termasuk timestamp otomatis!)
            $finalPath = Storage::disk('local')->path($report->final_xlsx_path);
            $book = IOFactory::load($finalPath);
            $sheet = $book->getActiveSheet();

            $this->assertSame('24/12/2026', $sheet->getCell('E5')->getValue());
            $this->assertSame('08:15', $sheet->getCell('F6')->getValue());
            $this->assertSame('08:45', $sheet->getCell('F7')->getValue());
            $this->assertSame('3 Bulan', $sheet->getCell('K7')->getValue());
            $this->assertSame('GMAW', $sheet->getCell('E8')->getValue());
            $this->assertSame('GMAW-003', $sheet->getCell('E9')->getValue());
            $this->assertSame('Line 1 Body 4', $sheet->getCell('E10')->getValue());

            $this->assertSame('Baik', $sheet->getCell('N15')->getValue());
            $this->assertSame('Kencang', $sheet->getCell('N16')->getValue());
            $this->assertSame('Fungsi', $sheet->getCell('N23')->getValue());
            $this->assertSame('Datar', $sheet->getCell('N27')->getValue());
            $this->assertSame('175', (string) $sheet->getCell('P27')->getValue());
            $this->assertSame('Ampere', $sheet->getCell('Q27')->getValue());
            $this->assertSame('Normal dalam rentang 160-200', $sheet->getCell('R27')->getValue());
            $this->assertSame('Datar', $sheet->getCell('N31')->getValue());
            $this->assertSame('24', (string) $sheet->getCell('P31')->getValue());
            $this->assertSame('Volt', $sheet->getCell('Q31')->getValue());
            $this->assertSame('OK', $sheet->getCell('N35')->getValue());
            $this->assertSame('Halus', $sheet->getCell('N37')->getValue());
            $this->assertSame('Bersih', $sheet->getCell('N39')->getValue());
            $this->assertSame('Tidak Berputar', $sheet->getCell('N40')->getValue());
            $this->assertSame('Ganti bearing fan', $sheet->getCell('R40')->getValue());
            $this->assertSame('Setiap 1 bulan', $sheet->getCell('N41')->getValue());
            $this->assertSame('Fan sudah diganti bearing dan berjalan normal.', $sheet->getCell('D42')->getValue());

            $this->assertSame('Dodi Firmansyah', $sheet->getCell('B52')->getValue());
            $this->assertSame('Wahyudi', $sheet->getCell('I53')->getValue());
            $this->assertSame('Hendro Pemeriksa', $sheet->getCell('N53')->getValue());
            $this->assertSame('Slamet Kepala MTC', $sheet->getCell('R53')->getValue());

            // 2 gambar tanda tangan PNG tersemat pada N48 & R48
            $drawings = $sheet->getDrawingCollection();
            $this->assertCount(2, $drawings);
            $coords = [];
            foreach ($drawings as $d) {
                $coords[] = $d->getCoordinates();
            }
            $this->assertEqualsCanonicalizing(['N48', 'R48'], $coords);

            // Pastikan tidak ada satupun placeholder tag [...] yang tertinggal di lembar final
            $maxR = $sheet->getHighestRow();
            $maxC = Coordinate::columnIndexFromString($sheet->getHighestColumn());
            for ($r = 1; $r <= $maxR; $r++) {
                for ($c = 1; $c <= $maxC; $c++) {
                    $v = $sheet->getCell([$c, $r])->getValue();
                    if (is_string($v)) {
                        $this->assertDoesNotMatchRegularExpression('/\[[^\[\]]+\]/', $v, "Tag tertinggal di sel {$r},{$c}: {$v}");
                    }
                }
            }

            $book->disconnectWorksheets();
        } finally {
            Carbon::setTestNow();
        }
    }
}
