<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Machine;
use App\Models\PmForm;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

class PmDataRoutingImportService
{
    /**
     * Item metadata bawaan Google Form yang otomatis terisi oleh sistem lokal
     * sehingga tidak perlu dibuat ulang sebagai pertanyaan checklist.
     */
    private const IGNORED_META_ITEMS = [
        'timestamp',
        'tanggal',
        'tanggal pemeriksaan',
        'waktu',
        'mesin',
        'nama mesin',
        'merek',
        'merk',
        'merek mesin',
        'no identitas',
        'no mesin',
        'nomor mesin',
        'lokasi',
        'lokasi mesin',
        'periode',
        'diperiksa oleh',
        'disetujui oleh',
        'email address',
    ];

    /**
     * Membaca file Excel export sheet `Data Routing` untuk dry-run preview
     * tanpa mengubah database.
     *
     * @return array{sheet_name: string, total_forms: int, total_items: int, forms: array<int, array<string, mixed>>}
     */
    public function preview(string $xlsxPath, int $branchId): array
    {
        if (! is_file($xlsxPath)) {
            throw new RuntimeException('Berkas Excel Data Routing tidak ditemukan.');
        }

        $reader = IOFactory::createReaderForFile($xlsxPath);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($xlsxPath);

        $sheet = $spreadsheet->getSheetByName('Data Routing') ?? $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray('', true, false, false);
        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        if (count($rows) < 2) {
            throw new RuntimeException('Isi sheet Data Routing kosong atau belum memiliki baris data.');
        }

        // Cari baris header (baris 1 atau 2)
        $headerIdx = $this->detectHeaderRow($rows);
        $headers = $rows[$headerIdx] ?? [];

        $colItem = -1;
        $colSheet = -1;
        $colFormCol = -1;
        $lembarPeriodCols = []; // colIndex => periodKey

        foreach ($headers as $cIdx => $hVal) {
            $norm = $this->normalizeHeader((string) $hVal);
            if ($norm === 'itempemeriksaan' || $norm === 'pertanyaan') {
                $colItem = $cIdx;
            } elseif (str_starts_with($norm, 'namasheet')) {
                $colSheet = $cIdx;
            } elseif ($norm === 'kolomform' || $norm === 'kolom') {
                $colFormCol = $cIdx;
            } elseif (preg_match('/^(lembar|lp\b)/i', trim((string) $hVal))) {
                $periodKey = $this->extractPeriodKey((string) $hVal);
                if ($periodKey !== null) {
                    $lembarPeriodCols[$cIdx] = $periodKey;
                }
            }
        }

        // Fallback standar Google Sheets Data Routing: B=Item(1), C=Nama Sheet(2), D=Kolom Form(3)
        if ($colItem < 0) {
            $colItem = 1;
        }
        if ($colSheet < 0) {
            $colSheet = 2;
        }
        if ($colFormCol < 0) {
            $colFormCol = 3;
        }

        $grouped = [];
        for ($r = $headerIdx + 1; $r < count($rows); $r++) {
            $row = $rows[$r];
            $itemRaw = trim((string) ($row[$colItem] ?? ''));
            $sheetRaw = trim((string) ($row[$colSheet] ?? ''));
            $formColRaw = trim((string) ($row[$colFormCol] ?? ''));

            if ($itemRaw === '' || $sheetRaw === '') {
                continue;
            }
            if ($formColRaw === '(-)') {
                continue; // Item sudah dihapus di Google Form
            }

            $itemClean = PmFormSchema::cleanTag($itemRaw);
            if ($itemClean === '' || in_array($itemClean, self::IGNORED_META_ITEMS, true)) {
                continue;
            }

            $detectedPeriods = [];
            foreach ($lembarPeriodCols as $cIdx => $periodKey) {
                $cellCoord = trim((string) ($row[$cIdx] ?? ''));
                if ($cellCoord !== '' && $cellCoord !== '-') {
                    if (! in_array($periodKey, $detectedPeriods, true)) {
                        $detectedPeriods[] = $periodKey;
                    }
                }
            }

            if (! isset($grouped[$sheetRaw])) {
                $formName = $this->deriveFormName($sheetRaw);
                $grouped[$sheetRaw] = [
                    'source_sheet_name' => $sheetRaw,
                    'name' => $formName,
                    'code' => 'PM-'.strtoupper(Str::slug($this->extractMachineBase($sheetRaw), '-')),
                    'supported_periods' => [],
                    'items' => [],
                    'seen_tags' => [],
                ];
            }

            if (isset($grouped[$sheetRaw]['seen_tags'][$itemClean])) {
                // Gabungkan period scopes jika item sama muncul dua kali
                $existingIdx = $grouped[$sheetRaw]['seen_tags'][$itemClean];
                $merged = array_values(array_unique(array_merge(
                    $grouped[$sheetRaw]['items'][$existingIdx]['period_scopes'],
                    $detectedPeriods
                )));
                $grouped[$sheetRaw]['items'][$existingIdx]['period_scopes'] = $merged;
                $grouped[$sheetRaw]['supported_periods'] = array_values(array_unique(array_merge(
                    $grouped[$sheetRaw]['supported_periods'],
                    $detectedPeriods
                )));
                continue;
            }

            $grouped[$sheetRaw]['seen_tags'][$itemClean] = count($grouped[$sheetRaw]['items']);
            $grouped[$sheetRaw]['items'][] = [
                'label' => $itemRaw,
                'excel_tag' => $itemRaw,
                'type' => $this->guessFieldType($itemRaw),
                'required' => true,
                'period_scopes' => $detectedPeriods,
                'photo_rule' => 'optional',
            ];
            $grouped[$sheetRaw]['supported_periods'] = array_values(array_unique(array_merge(
                $grouped[$sheetRaw]['supported_periods'],
                $detectedPeriods
            )));
        }

        // Cocokkan eksistensi di DB & kandidat mesin untuk preview
        $existingForms = PmForm::where('branch_id', $branchId)->get()->keyBy(fn (PmForm $f) => mb_strtolower($f->name, 'UTF-8'));
        $branchMachines = Machine::where('branch_id', $branchId)->where('active', true)->get(['id', 'name', 'code', 'form_name']);
        $qrResolver = new PmQrResolverService();

        $forms = [];
        $totalItems = 0;
        foreach ($grouped as $g) {
            unset($g['seen_tags']);
            if ($g['items'] === []) {
                continue;
            }

            if ($g['supported_periods'] === []) {
                $g['supported_periods'] = ['1_bulan', '3_bulan', '6_bulan'];
            } else {
                $order = array_keys(config('pm.periods', []));
                $g['supported_periods'] = array_values(array_intersect($order, $g['supported_periods']));
            }

            $g['items'] = PmFormSchema::normalize($g['items']);
            $g['item_count'] = count($g['items']);
            $g['exists'] = $existingForms->has(mb_strtolower($g['name'], 'UTF-8'));

            $baseNorm = $qrResolver->normalizeComparable($this->extractMachineBase($g['source_sheet_name']));
            $formNorm = $qrResolver->normalizeComparable($g['name']);
            $matchedMachineIds = $branchMachines->filter(function (Machine $m) use ($qrResolver, $baseNorm, $formNorm): bool {
                $mFormNorm = $qrResolver->normalizeComparable($m->form_name);
                if ($mFormNorm !== '' && $mFormNorm === $formNorm) {
                    return true;
                }

                return $baseNorm !== '' && $qrResolver->normalizeComparable($m->name) === $baseNorm;
            })->pluck('id')->values()->all();

            $g['matched_machine_ids'] = $matchedMachineIds;
            $g['matched_machine_count'] = count($matchedMachineIds);

            $totalItems += $g['item_count'];
            $forms[] = $g;
        }

        usort($forms, static fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

        return [
            'sheet_name' => $sheet->getTitle(),
            'total_forms' => count($forms),
            'total_items' => $totalItems,
            'forms' => $forms,
        ];
    }

    /**
     * Menyimpan hasil preview import Data Routing ke database (`mstrs_pm_forms` & opsional `mstrs_pm_form_machines`).
     *
     * @param  array<int, array<string, mixed>>  $formsPayload
     * @return array{created: int, updated: int, linked_machines: int}
     */
    public function commit(array $formsPayload, int $branchId, bool $autoLinkMachines = true): array
    {
        $created = 0;
        $updated = 0;
        $linkedMachines = 0;

        DB::transaction(function () use ($formsPayload, $branchId, $autoLinkMachines, &$created, &$updated, &$linkedMachines) {
            foreach ($formsPayload as $item) {
                $name = trim((string) ($item['name'] ?? ''));
                $schema = PmFormSchema::normalize($item['items'] ?? []);
                if ($name === '' || $schema === []) {
                    continue;
                }

                $periods = is_array($item['supported_periods'] ?? null) && $item['supported_periods'] !== []
                    ? array_values($item['supported_periods'])
                    : ['1_bulan', '3_bulan', '6_bulan'];

                $existing = PmForm::where('branch_id', $branchId)
                    ->where('name', $name)
                    ->first();

                if ($existing) {
                    $existing->fill([
                        'source_sheet_name' => $item['source_sheet_name'] ?? $existing->source_sheet_name,
                        'supported_periods' => $periods,
                        'schema' => $schema,
                        'active' => true,
                    ])->save();
                    $form = $existing;
                    $updated++;
                } else {
                    $form = PmForm::create([
                        'branch_id' => $branchId,
                        'code' => Str::limit(trim((string) ($item['code'] ?? '')), 60, '') ?: null,
                        'name' => $name,
                        'source_sheet_name' => $item['source_sheet_name'] ?? null,
                        'supported_periods' => $periods,
                        'schema' => $schema,
                        'active' => true,
                    ]);
                    $created++;
                }

                if ($autoLinkMachines && ! empty($item['matched_machine_ids']) && is_array($item['matched_machine_ids'])) {
                    $validIds = Machine::where('branch_id', $branchId)
                        ->whereIn('id', array_map('intval', $item['matched_machine_ids']))
                        ->pluck('id')
                        ->all();

                    if ($validIds !== []) {
                        $syncData = [];
                        foreach ($validIds as $mId) {
                            $syncData[$mId] = ['active' => true];
                        }
                        $form->machines()->syncWithoutDetaching($syncData);
                        $linkedMachines += count($validIds);
                    }
                }

                ActivityLog::record($form, 'pm_form_imported', [
                    'source_sheet_name' => $form->source_sheet_name,
                    'item_count' => count($schema),
                ]);
            }
        });

        return [
            'created' => $created,
            'updated' => $updated,
            'linked_machines' => $linkedMachines,
        ];
    }

    private function detectHeaderRow(array $rows): int
    {
        $limit = min(5, count($rows));
        for ($i = 0; $i < $limit; $i++) {
            $norms = array_map(fn ($v) => $this->normalizeHeader((string) $v), $rows[$i]);
            if (in_array('itempemeriksaan', $norms, true) || $this->containsPrefix($norms, 'namasheet')) {
                return $i;
            }
        }

        return count($rows) > 1 ? 1 : 0;
    }

    private function containsPrefix(array $norms, string $prefix): bool
    {
        foreach ($norms as $n) {
            if (str_starts_with($n, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function normalizeHeader(string $header): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower($header, 'UTF-8'));
    }

    private function extractPeriodKey(string $header): ?string
    {
        $lower = mb_strtolower($header, 'UTF-8');
        if (preg_match('/\b1\s*bulan/i', $lower)) {
            return '1_bulan';
        }
        if (preg_match('/\b3\s*bulan/i', $lower)) {
            return '3_bulan';
        }
        if (preg_match('/\b6\s*bulan/i', $lower)) {
            return '6_bulan';
        }
        if (preg_match('/\b(1\s*tahun|12\s*bulan)/i', $lower)) {
            return '1_tahun';
        }

        return null;
    }

    private function extractMachineBase(string $sheetName): string
    {
        $clean = trim((string) preg_replace('/^forms?\s+responses?\s*[:\-_\/]?\s*/i', '', $sheetName));

        return $clean !== '' ? $clean : trim($sheetName);
    }

    private function deriveFormName(string $sheetName): string
    {
        $base = $this->extractMachineBase($sheetName);
        if (preg_match('/^(prd\s+)?maintenance\s*-/i', $base)) {
            return $base;
        }

        return 'Maintenance - '.$base;
    }

    private function guessFieldType(string $label): string
    {
        $lower = mb_strtolower($label, 'UTF-8');
        if (preg_match('/\b(catatan|keterangan|temuan|komentar|note|rekomendasi|tindakan)\b/i', $lower)) {
            return 'textarea';
        }
        if (preg_match('/\b(tekanan|suhu|temperatur|ampere|volt|tegangan|rpm|hour\s*meter|hm|jam\s*kerja|bar|psi|mm)\b/i', $lower)) {
            return 'text';
        }

        return 'condition';
    }
}
