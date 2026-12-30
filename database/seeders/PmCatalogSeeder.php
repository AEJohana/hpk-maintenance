<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Machine;
use App\Models\PmExcelTemplate;
use App\Models\PmForm;
use App\Services\PmExcelTemplateService;
use App\Services\PmFormSchema;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PmCatalogSeeder extends Seeder
{
    /**
     * Seeder idempoten untuk seluruh Form & Template Excel Preventive Maintenance
     * (83 Form PM · 134 Template Excel siap cetak A4).
     *
     * - Form GMAW tetap dikelola oleh PmGmawTemplateSeeder / PmGmawTemplateBuilder.
     * - 82 Form PM lainnya + 133 Template Excel dimuat dari katalog offline lokal
     *   `database/data/pm_catalog.json` dan `database/data/templates/*.xlsx`.
     * - Aman dijalankan berulang kali (updateOrCreate + syncWithoutDetaching).
     */
    public function run(): void
    {
        // 1. Pastikan form & template referensi GMAW tetap sinkron dan utuh
        $this->call(PmGmawTemplateSeeder::class);

        $catalogPath = database_path('data/pm_catalog.json');
        if (! is_file($catalogPath)) {
            $this->command?->warn("Katalog PM tidak ditemukan di: {$catalogPath}");

            return;
        }

        $catalog = json_decode((string) file_get_contents($catalogPath), true);
        $forms = is_array($catalog['forms'] ?? null) ? $catalog['forms'] : [];
        if ($forms === []) {
            $this->command?->warn('Daftar form di pm_catalog.json kosong.');

            return;
        }

        $templateService = app(PmExcelTemplateService::class);

        $branchIds = Branch::query()->pluck('id')->all();
        if ($branchIds === []) {
            $branchIds = [Branch::firstOrCreate(['name' => 'Cabang Utama'])->id];
        }

        $seededForms = 0;
        $seededTemplates = 0;
        $linkedMachinesTotal = 0;
        $unmatchedTemplates = [];

        foreach ($branchIds as $branchId) {
            $branchMachines = Machine::query()
                ->where('branch_id', (int) $branchId)
                ->where('active', true)
                ->get(['id', 'code', 'name', 'brand', 'model', 'form_name']);

            foreach ($forms as $def) {
                $normalizedSchema = PmFormSchema::normalize($def['schema'] ?? []);
                $supportedPeriods = array_values(array_filter((array) ($def['supported_periods'] ?? [])));
                if ($supportedPeriods === []) {
                    $supportedPeriods = ['3_bulan'];
                }

                $form = PmForm::updateOrCreate(
                    [
                        'branch_id' => (int) $branchId,
                        'name' => $def['name'],
                    ],
                    [
                        'code' => $def['code'] ?? null,
                        'source_sheet_name' => $def['source_sheet_name'] ?? null,
                        'description' => $def['description'] ?? null,
                        'supported_periods' => $supportedPeriods,
                        'schema' => $normalizedSchema,
                        'active' => true,
                    ]
                );
                $seededForms++;

                // Tautkan otomatis mesin aktif yang cocok tanpa menghapus tautan manual admin
                $matchedMachines = $this->matchBranchMachines($branchMachines, $def['machine_matchers'] ?? []);
                if ($matchedMachines->isNotEmpty()) {
                    $defaultPeriod = $supportedPeriods[0];
                    $syncData = [];
                    foreach ($matchedMachines as $m) {
                        $syncData[$m->id] = [
                            'default_period' => $defaultPeriod,
                            'active' => true,
                        ];
                    }
                    $form->machines()->syncWithoutDetaching($syncData);
                    $linkedMachinesTotal += $matchedMachines->count();
                }

                // Daftarkan & validasi seluruh template Excel (.xlsx) untuk form ini
                foreach ((array) ($def['templates'] ?? []) as $tplDef) {
                    $filename = (string) ($tplDef['filename'] ?? '');
                    $sourcePath = database_path('data/templates/'.$filename);
                    if ($filename === '' || ! is_file($sourcePath)) {
                        $this->command?->warn("Template Excel tidak ditemukan: {$sourcePath}");

                        continue;
                    }

                    $period = (string) ($tplDef['period'] ?? $supportedPeriods[0]);
                    $brandFilter = trim((string) ($tplDef['brand_filter'] ?? '')) ?: null;

                    $brandSlug = $brandFilter !== null ? '_'.Str::slug($brandFilter, '_') : '';
                    $relPath = "pm-templates/{$form->id}/{$period}{$brandSlug}_v1.xlsx";

                    Storage::disk('local')->put($relPath, (string) file_get_contents($sourcePath));
                    $absPath = Storage::disk('local')->path($relPath);

                    $inspection = $templateService->inspect($absPath, $form);
                    if (! empty($inspection['unmatched'])) {
                        $unmatchedTemplates[] = "{$tplDef['name']}: ".implode(', ', $inspection['unmatched']);
                    }

                    $existing = PmExcelTemplate::query()
                        ->where('pm_form_id', $form->id)
                        ->where('period', $period)
                        ->where(function ($q) use ($brandFilter) {
                            if ($brandFilter === null) {
                                $q->whereNull('brand_filter')->orWhere('brand_filter', '');
                            } else {
                                $q->where('brand_filter', $brandFilter);
                            }
                        })
                        ->where('active', true)
                        ->first();

                    $payload = [
                        'branch_id' => (int) $branchId,
                        'name' => (string) ($tplDef['name'] ?? $filename),
                        'document_code' => $tplDef['document_code'] ?? null,
                        'file_path' => $relPath,
                        'original_filename' => $filename,
                        'detected_tags' => $inspection['detected_tags'],
                        'tag_validation' => [
                            'system_tags' => $inspection['system_tags'],
                            'matched_fields' => $inspection['matched_fields'],
                            'unmatched' => $inspection['unmatched'],
                        ],
                        'active' => true,
                    ];

                    if ($existing) {
                        $existing->update($payload);
                    } else {
                        PmExcelTemplate::create(array_merge($payload, [
                            'pm_form_id' => $form->id,
                            'period' => $period,
                            'brand_filter' => $brandFilter,
                            'version' => 1,
                        ]));
                    }

                    $seededTemplates++;
                }
            }
        }

        $this->command?->info(
            "PmCatalogSeeder selesai: {$seededForms} form katalog (+ GMAW), {$seededTemplates} template Excel (+ GMAW), {$linkedMachinesTotal} tautan mesin."
        );

        if ($unmatchedTemplates !== []) {
            $this->command?->warn('Ditemukan tag tidak dikenali pada: '.implode(' | ', $unmatchedTemplates));
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Machine>  $branchMachines
     * @param  array<string, mixed>  $matchers
     * @return \Illuminate\Support\Collection<int, Machine>
     */
    private function matchBranchMachines($branchMachines, array $matchers)
    {
        $normFormNames = array_values(array_filter(array_map(
            fn ($v) => $this->normalizeComparable((string) $v),
            (array) ($matchers['match_form_names'] ?? [])
        )));
        $normMachineNames = array_values(array_filter(array_map(
            fn ($v) => $this->normalizeComparable((string) $v),
            (array) ($matchers['match_machine_names'] ?? [])
        )));
        $normCodes = array_values(array_filter(array_map(
            fn ($v) => mb_strtolower(trim((string) $v), 'UTF-8'),
            (array) ($matchers['match_codes'] ?? [])
        )));
        $excludeCodes = array_values(array_filter(array_map(
            fn ($v) => mb_strtolower(trim((string) $v), 'UTF-8'),
            (array) ($matchers['exclude_codes'] ?? [])
        )));

        if ($normFormNames === [] && $normMachineNames === [] && $normCodes === []) {
            return collect();
        }

        return $branchMachines->filter(function (Machine $machine) use ($normFormNames, $normMachineNames, $normCodes, $excludeCodes): bool {
            $codeLow = mb_strtolower(trim((string) $machine->code), 'UTF-8');
            if ($excludeCodes !== [] && in_array($codeLow, $excludeCodes, true)) {
                return false;
            }

            if ($normCodes !== [] && in_array($codeLow, $normCodes, true)) {
                return true;
            }

            $formNorm = $this->normalizeComparable((string) $machine->form_name);
            if ($formNorm !== '' && in_array($formNorm, $normFormNames, true)) {
                return true;
            }

            $nameNorm = $this->normalizeComparable((string) $machine->name);
            if ($nameNorm !== '' && in_array($nameNorm, $normMachineNames, true)) {
                return true;
            }

            return false;
        })->values();
    }

    private function normalizeComparable(string $value): string
    {
        $clean = mb_strtolower(trim($value), 'UTF-8');
        $clean = str_replace(['"', '“', '”', "'", '’', '`'], '', $clean);
        $clean = (string) preg_replace('/\s*\/\s*/', '/', $clean);
        $clean = (string) preg_replace('/\s*-\s*/', ' - ', $clean);
        $clean = (string) preg_replace('/\s+/', ' ', $clean);

        return trim($clean);
    }
}
