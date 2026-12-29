<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Machine;
use App\Models\PmExcelTemplate;
use App\Models\PmForm;
use App\Services\PmExcelTemplateService;
use App\Services\PmFormSchema;
use App\Services\PmGmawTemplateBuilder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class PmGmawTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $builder = app(PmGmawTemplateBuilder::class);
        $templateService = app(PmExcelTemplateService::class);
        $def = PmGmawTemplateBuilder::formDefinition();

        // Buat salinan referensi master .xlsx yang dapat dibuka/diedit langsung di Excel
        $referencePath = database_path('data/templates/'.PmGmawTemplateBuilder::DEFAULT_FILENAME);
        $builder->buildToPath($referencePath);

        // Temukan seluruh cabang yang memiliki mesin GMAW (fallback ke cabang pertama bila belum diseed)
        $gmawMachines = Machine::query()
            ->where(function ($q) {
                $q->where('form_name', PmGmawTemplateBuilder::FORM_NAME)
                    ->orWhereRaw('LOWER(name) = ?', ['gmaw']);
            })
            ->get();

        $branchIds = $gmawMachines->pluck('branch_id')->filter()->unique()->values();
        if ($branchIds->isEmpty()) {
            $branchIds = collect([Branch::firstOrCreate(['name' => 'Cabang Utama'])->id]);
        }

        $normalizedSchema = PmFormSchema::normalize($def['schema']);

        foreach ($branchIds as $branchId) {
            $form = PmForm::updateOrCreate(
                [
                    'branch_id' => (int) $branchId,
                    'name' => $def['name'],
                ],
                [
                    'code' => $def['code'],
                    'source_sheet_name' => $def['source_sheet_name'],
                    'description' => $def['description'],
                    'supported_periods' => $def['supported_periods'],
                    'schema' => $normalizedSchema,
                    'active' => true,
                ]
            );

            // Tautkan otomatis seluruh mesin GMAW aktif di cabang ini tanpa menghapus tautan manual lain
            $branchMachines = $gmawMachines->where('branch_id', (int) $branchId)->where('active', true);
            if ($branchMachines->isNotEmpty()) {
                $syncData = [];
                foreach ($branchMachines as $m) {
                    $syncData[$m->id] = [
                        'default_period' => PmGmawTemplateBuilder::PERIOD,
                        'active' => true,
                    ];
                }
                $form->machines()->syncWithoutDetaching($syncData);
            }

            // Simpan & validasi template Excel aktif untuk (form, periode 3_bulan, umum/semua merek)
            $relPath = "pm-templates/{$form->id}/".PmGmawTemplateBuilder::PERIOD.'_gmaw_v1.xlsx';
            $absPath = Storage::disk('local')->path($relPath);
            $builder->buildToPath($absPath);

            $inspection = $templateService->inspect($absPath, $form);

            $existing = PmExcelTemplate::query()
                ->where('pm_form_id', $form->id)
                ->where('period', PmGmawTemplateBuilder::PERIOD)
                ->where(function ($q) {
                    $q->whereNull('brand_filter')->orWhere('brand_filter', '');
                })
                ->where('active', true)
                ->first();

            $payload = [
                'branch_id' => (int) $branchId,
                'name' => PmGmawTemplateBuilder::TEMPLATE_NAME,
                'document_code' => PmGmawTemplateBuilder::DOCUMENT_CODE,
                'file_path' => $relPath,
                'original_filename' => PmGmawTemplateBuilder::DEFAULT_FILENAME,
                'detected_tags' => $inspection['detected_tags'],
                'tag_validation' => [
                    'system_tags' => $inspection['system_tags'],
                    'matched_fields' => $inspection['matched_fields'],
                    'unmatched' => $inspection['unmatched'],
                ],
                'active' => true,
            ];

            if ($existing) {
                // Jika template aktif saat ini memang milik seeder ini, perbarui di tempat agar idempotent
                if ($existing->original_filename === PmGmawTemplateBuilder::DEFAULT_FILENAME) {
                    $existing->update($payload);
                }
            } else {
                $nextVersion = (int) PmExcelTemplate::query()
                    ->where('pm_form_id', $form->id)
                    ->where('period', PmGmawTemplateBuilder::PERIOD)
                    ->where(function ($q) {
                        $q->whereNull('brand_filter')->orWhere('brand_filter', '');
                    })
                    ->max('version') + 1;

                PmExcelTemplate::create(array_merge($payload, [
                    'pm_form_id' => $form->id,
                    'period' => PmGmawTemplateBuilder::PERIOD,
                    'brand_filter' => null,
                    'version' => $nextVersion,
                ]));
            }

            $matchedCount = count($inspection['system_tags']) + count($inspection['matched_fields']);
            $unmatchedCount = count($inspection['unmatched']);
            $this->command?->info(
                "Template PM [{$form->name}] (3 Bulan · {$matchedCount} tag cocok, {$unmatchedCount} belum cocok) diterapkan untuk {$branchMachines->count()} mesin GMAW."
            );
        }
    }
}
