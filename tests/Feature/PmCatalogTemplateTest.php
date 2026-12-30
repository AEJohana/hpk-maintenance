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
use App\Services\PmExcelTemplateService;
use App\Services\PmQrResolverService;
use Database\Seeders\MachineSpreadsheetSeeder;
use Database\Seeders\PmCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class PmCatalogTemplateTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(Branch $branch, Location $location, string $name, string $username, array $modules): User
    {
        $user = User::create([
            'name' => $name,
            'username' => $username,
            'password' => Hash::make('password1234'),
            'branch_id' => $branch->id,
            'location_id' => $location->id,
            'active' => true,
        ]);
        $user->syncLocations([$location->id]);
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

    public function test_pm_catalog_seeder_is_idempotent_creates_all_83_forms_134_valid_templates_and_links_all_operational_machines(): void
    {
        Storage::fake('local');

        $this->seed(MachineSpreadsheetSeeder::class);
        $this->seed(PmCatalogSeeder::class);
        // Jalankan ulang untuk memastikan 100% idempoten
        $this->seed(PmCatalogSeeder::class);

        $this->assertDatabaseCount(PmForm::class, 83);
        $this->assertDatabaseCount(PmExcelTemplate::class, 134);

        $templates = PmExcelTemplate::with('pmForm')->get();
        foreach ($templates as $tpl) {
            $this->assertTrue($tpl->active, "Template {$tpl->name} harus aktif.");
            $this->assertSame(1, $tpl->version, "Idempotensi gagal: versi {$tpl->name} berubah menjadi {$tpl->version}.");
            $this->assertTrue(Storage::disk('local')->exists($tpl->file_path), "Berkas storage tidak ditemukan untuk {$tpl->name}.");
            $this->assertSame(
                [],
                $tpl->tag_validation['unmatched'] ?? null,
                "Template {$tpl->name} ({$tpl->original_filename}) memiliki tag tidak dikenali: ".json_encode($tpl->tag_validation['unmatched'] ?? [])
            );
        }

        // Pastikan seluruh mesin operasional (non uji coba) tertaut minimal ke 1 Form PM aktif
        $resolver = app(PmQrResolverService::class);
        $operationalMachines = Machine::query()
            ->where('active', true)
            ->whereRaw('LOWER(name) NOT LIKE ?', ['%uji coba%'])
            ->get();

        $this->assertGreaterThan(500, $operationalMachines->count());

        $unlinked = [];
        foreach ($operationalMachines as $machine) {
            $forms = $resolver->resolveFormsForMachine($machine, $machine->form_name);
            if ($forms->isEmpty()) {
                $unlinked[] = "{$machine->code} | {$machine->name} | {$machine->form_name}";
            }
        }

        $this->assertSame([], $unlinked, 'Masih ada mesin operasional yang belum terhubung ke Form PM: '.implode('; ', array_slice($unlinked, 0, 10)));
    }

    public function test_brand_model_and_code_template_resolution_for_multi_variant_machines(): void
    {
        Storage::fake('local');

        $this->seed(MachineSpreadsheetSeeder::class);
        $this->seed(PmCatalogSeeder::class);

        $templateService = app(PmExcelTemplateService::class);

        $assertResolved = function (string $machineCode, string $period, ?string $expectedBrandFilter) use ($templateService): void {
            $machine = Machine::where('code', $machineCode)->firstOrFail();
            $form = $machine->pmForms()->where('mstrs_pm_forms.active', true)->firstOrFail();

            $report = new PmReport([
                'branch_id' => $machine->branch_id,
                'machine_id' => $machine->id,
                'pm_form_id' => $form->id,
                'period' => $period,
                'machine_snapshot' => [
                    'code' => $machine->code,
                    'name' => $machine->name,
                    'brand' => $machine->brand,
                    'model' => $machine->model,
                ],
            ]);

            $resolved = $templateService->resolveTemplateForReport($report);
            $this->assertNotNull($resolved, "Template tidak ditemukan untuk mesin {$machineCode} periode {$period}.");
            $this->assertSame($expectedBrandFilter, $resolved->brand_filter, "Salah memilih varian template untuk {$machineCode} periode {$period} (mendapat {$resolved->name}).");
        };

        // CNC Lathe: Okuma vs Liouy Hsing (1B & 3B) + Umum (6B)
        $assertResolved('A-01-02', '1_bulan', 'Okuma');
        $assertResolved('A-01-02', '3_bulan', 'Okuma');
        $assertResolved('A-01-02', '6_bulan', null);
        $assertResolved('A-01-07', '1_bulan', 'Liouy Hsing');
        $assertResolved('A-01-07', '3_bulan', 'Liouy Hsing');
        $assertResolved('A-01-07', '6_bulan', null);

        // Honing Vertical: E-05-02 vs E-05-03 (3B) + Umum (1B & 6B)
        $assertResolved('E-05-02', '1_bulan', null);
        $assertResolved('E-05-02', '3_bulan', 'E-05-02');
        $assertResolved('E-05-02', '6_bulan', null);
        $assertResolved('E-05-03', '3_bulan', 'E-05-03');

        // Kompressor Screw Sullair: WS 3708 AC, WS 7508 AC, WS55 (tanpa spasi!)
        $assertResolved('9', '1_bulan', 'WS 37');
        $assertResolved('10', '1_bulan', 'WS 75');
        $assertResolved('11', '1_bulan', 'WS 55');
    }

    public function test_end_to_end_lifecycle_and_excel_render_for_multi_phase_and_multi_period_forms(): void
    {
        Storage::fake('local');

        $this->seed(MachineSpreadsheetSeeder::class);
        $this->seed(PmCatalogSeeder::class);

        $branch = Branch::firstOrFail();
        $location = Location::firstOrFail();
        $technician = $this->makeUser($branch, $location, 'Teknisi PM', 'teknisi.pm.test', ['pm_input']);
        $examiner = $this->makeUser($branch, $location, 'Pemeriksa PM', 'pemeriksa.pm.test', ['pm_examine']);
        $approver = $this->makeUser($branch, $location, 'Kepala MTC', 'approver.pm.test', ['pm_approve', 'pm_export', 'pm_templates']);

        $scenarios = [
            ['code' => 'C-09-02', 'period' => '3_bulan'], // Bandsaw (R/S/T 3 fasa + shared note_tag)
            ['code' => 'A-01-02', 'period' => '1_bulan'], // CNC Lathe Okuma 1 Bulan
            ['code' => 'A-01-07', 'period' => '3_bulan'], // CNC Lathe Liouy Hsing 3 Bulan
            ['code' => 'E-05-02', 'period' => '3_bulan'], // Honing Vertical E-05-02 (TTD ditambahkan)
            ['code' => '11', 'period' => '1_bulan'],      // Kompressor Screw WS55 -> WS 55
        ];

        try {
            foreach ($scenarios as $idx => $sc) {
                $machine = Machine::where('code', $sc['code'])->firstOrFail();
                $form = $machine->pmForms()->where('mstrs_pm_forms.active', true)->firstOrFail();

                Carbon::setTestNow(Carbon::create(2026, 12, 30, 8 + $idx, 10, 0, 'Asia/Jakarta'));

                // 1. Scan QR
                $this->actingAs($technician)
                    ->post(route('pm.scan.resolve'), [
                        'lookup' => 'qr',
                        'code' => $machine->qr_value,
                    ])
                    ->assertRedirect(route('pm.scan'));

                // 2. Buat draft
                $this->actingAs($technician)
                    ->post(route('pm.store'), [
                        'machine_id' => $machine->id,
                        'pm_form_id' => $form->id,
                        'period' => $sc['period'],
                    ])
                    ->assertRedirect();

                $report = PmReport::latest('id')->firstOrFail();

                // 3. Isi seluruh field periode tersebut secara valid + catatan tindakan pada item pertama
                Carbon::setTestNow(Carbon::create(2026, 12, 30, 8 + $idx, 42, 0, 'Asia/Jakarta'));

                $fields = $form->fieldsForPeriod($sc['period']);
                $answers = [];
                $taggedNoteText = "Tindakan uji {$sc['code']}";
                $addedNote = false;

                foreach ($fields as $f) {
                    $key = $f['key'];
                    $type = $f['type'] ?? 'condition';
                    $val = match ($type) {
                        'condition' => 'OK',
                        'choice' => (string) ($f['options'][0] ?? 'OK'),
                        'number' => '380',
                        'date' => '2026-12-30',
                        default => $key === 'diterima_oleh' ? 'PIC Produksi Uji' : 'Normal',
                    };
                    $note = '';
                    if (! $addedNote && ! empty($f['note_tag'])) {
                        $note = $taggedNoteText;
                        $addedNote = true;
                    }
                    $answers[$key] = ['value' => $val, 'note' => $note];
                }

                $this->actingAs($technician)
                    ->post(route('pm.save', $report), [
                        'action' => 'submit',
                        'answers' => $answers,
                        'notes' => "Catatan umum uji {$sc['code']}.",
                    ])
                    ->assertRedirect(route('pm.show', $report));

                // 4. Pemeriksaan Tahap 1 + TTD
                $this->actingAs($examiner)
                    ->post(route('pm.examine', $report), [
                        'decision' => 'pass',
                        'note' => 'Sesuai standar.',
                        'signature' => $this->samplePngSignature(),
                    ])
                    ->assertRedirect(route('pm.show', $report));

                // 5. Persetujuan Tahap 2 + TTD -> generate final .xlsx
                $this->actingAs($approver)
                    ->post(route('pm.approve', $report), [
                        'decision' => 'approve',
                        'note' => 'Disetujui.',
                        'signature' => $this->samplePngSignature(),
                    ])
                    ->assertRedirect(route('pm.show', $report));

                $report->refresh();
                $this->assertSame(PmReport::STATUS_APPROVED, $report->status);
                $this->assertTrue($report->hasFinalXlsx(), "File final .xlsx gagal dibuat untuk {$sc['code']} ({$sc['period']}).");

                // 6. Verifikasi isi Excel final: ZERO tag [...] tersisa, label header kolom B utuh, 2 gambar TTD, & catatan note_tag tertulis
                $finalPath = Storage::disk('local')->path($report->final_xlsx_path);
                $book = IOFactory::load($finalPath);
                $sheet = $book->getActiveSheet();

                $this->assertSame('Tanggal Pelaksanaan', trim((string) $sheet->getCell('B5')->getValue()), "Label header B5 rusak pada {$sc['code']}.");
                $this->assertSame('Waktu Pelaksanaan', trim((string) $sheet->getCell('B6')->getValue()), "Label header B6 rusak pada {$sc['code']}.");
                $this->assertStringContainsString('Mesin', (string) $sheet->getCell('B8')->getValue(), "Label header B8 rusak pada {$sc['code']}.");
                $this->assertCount(2, $sheet->getDrawingCollection(), "Harus ada tepat 2 gambar TTD PNG pada {$sc['code']} ({$sc['period']}).");

                $maxR = $sheet->getHighestRow();
                $maxC = Coordinate::columnIndexFromString($sheet->getHighestColumn());
                $foundNote = false;
                for ($r = 1; $r <= $maxR; $r++) {
                    for ($c = 1; $c <= $maxC; $c++) {
                        $v = $sheet->getCell([$c, $r])->getValue();
                        if (! is_string($v)) {
                            continue;
                        }
                        if ($addedNote && str_contains($v, $taggedNoteText)) {
                            $foundNote = true;
                        }
                        $this->assertDoesNotMatchRegularExpression(
                            '/\[[^\[\]]+\]/',
                            $v,
                            "Masih ada placeholder tag tertinggal di {$sc['code']} ({$sc['period']}) sel R{$r}C{$c}: {$v}"
                        );
                    }
                }

                if ($addedNote) {
                    $this->assertTrue($foundNote, "Catatan grup note_tag '{$taggedNoteText}' tidak tercetak di Excel untuk {$sc['code']} ({$sc['period']}).");
                }

                $book->disconnectWorksheets();
                unset($book);
            }
        } finally {
            Carbon::setTestNow();
        }
    }
}
