<?php

namespace App\Services;

use App\Models\PmExcelTemplate;
use App\Models\PmForm;
use App\Models\PmReport;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;

class PmExcelTemplateService
{
    /**
     * Daftar System Tag standar yang otomatis tersedia untuk seluruh template Excel (.xlsx).
     *
     * @return array<string, string>
     */
    public static function systemTagCatalog(): array
    {
        return [
            '[id_laporan]' => 'Kode unik laporan (contoh: LAP-20261224-0001)',
            '[tanggal_pemeriksaan]' => 'Tanggal pelaksanaan (dd/mm/yyyy, otomatis dari timestamp pengisian) — alias: [tanggal]',
            '[waktu_mulai]' => 'Jam mulai pengisian (HH:mm WIB, otomatis dari timestamp mulai draft)',
            '[waktu_selesai]' => 'Jam selesai pengisian (HH:mm WIB, otomatis dari timestamp kirim laporan)',
            '[periode]' => 'Periode PM (1 Bulan / 3 Bulan / 6 Bulan / 1 Tahun)',
            '[nama_mesin]' => 'Nama mesin — alias: [mesin]',
            '[no_mesin]' => 'Nomor/kode mesin — alias: [no_identitas]',
            '[merek_mesin]' => 'Merek mesin — alias: [merek], [merk]',
            '[model]' => 'Model/tipe mesin',
            '[nomor_seri]' => 'Nomor seri mesin',
            '[nomor_aset]' => 'Nomor aset mesin',
            '[lokasi]' => 'Lokasi/line penempatan mesin',
            '[area]' => 'Area/gedung penempatan mesin (alias legacy: [bagian])',
            '[catatan]' => 'Catatan umum laporan PM',
            '[dibuat_oleh]' => 'Nama teknisi pengisi form — alias: [teknisi]',
            '[waktu_submit]' => 'Waktu pengiriman laporan',
            '[diperiksa_oleh]' => 'Nama Pemeriksa (Tahap 1) — alias: [Diperiksa Oleh]',
            '[waktu_diperiksa]' => 'Waktu pemeriksaan Tahap 1',
            '[catatan_pemeriksaan]' => 'Catatan/hasil Pemeriksa Tahap 1',
            '[disetujui_oleh]' => 'Nama Penyetuju (Tahap 2) — alias: [Disetujui Oleh]',
            '[waktu_disetujui]' => 'Waktu persetujuan Tahap 2',
            '[catatan_persetujuan]' => 'Catatan Penyetuju Tahap 2',
            '[ttd_pemeriksa]' => 'Gambar tanda tangan kanvas Pemeriksa (Tahap 1)',
            '[ttd_penyetuju]' => 'Gambar tanda tangan kanvas Penyetuju (Tahap 2)',
        ];
    }

    /**
     * Peta alias canonical key -> canonical system key.
     *
     * @return array<string, string>
     */
    private static function systemTagAliases(): array
    {
        return [
            'id laporan' => 'id_laporan',
            'tanggal' => 'tanggal_pemeriksaan',
            'tanggal pemeriksaan' => 'tanggal_pemeriksaan',
            'tanggal pelaksanaan' => 'tanggal_pemeriksaan',
            'waktu mulai' => 'waktu_mulai',
            'jam mulai' => 'waktu_mulai',
            'mulai' => 'waktu_mulai',
            'waktu selesai' => 'waktu_selesai',
            'jam selesai' => 'waktu_selesai',
            'selesai' => 'waktu_selesai',
            'timestamp' => 'waktu_submit',
            'waktu submit' => 'waktu_submit',
            'periode' => 'periode',
            'mesin' => 'nama_mesin',
            'nama mesin' => 'nama_mesin',
            'no mesin' => 'no_mesin',
            'nomor mesin' => 'no_mesin',
            'no identitas' => 'no_mesin',
            'identitas' => 'no_mesin',
            'merek' => 'merek_mesin',
            'merk' => 'merek_mesin',
            'merek mesin' => 'merek_mesin',
            'model' => 'model',
            'nomor seri' => 'nomor_seri',
            'no seri' => 'nomor_seri',
            'nomor aset' => 'nomor_aset',
            'no aset' => 'nomor_aset',
            'lokasi' => 'lokasi',
            'lokasi mesin' => 'lokasi',
            'area' => 'area',
            'gedung' => 'area',
            'bagian' => 'area',
            'departemen' => 'area',
            'catatan' => 'catatan',
            'keterangan' => 'catatan',
            'dibuat oleh' => 'dibuat_oleh',
            'dibuat oleh teknisi' => 'dibuat_oleh',
            'dibuat oleh ( teknisi )' => 'dibuat_oleh',
            'teknisi' => 'dibuat_oleh',
            'diperiksa oleh' => 'diperiksa_oleh',
            'waktu diperiksa' => 'waktu_diperiksa',
            'tanggal diperiksa' => 'waktu_diperiksa',
            'catatan pemeriksaan' => 'catatan_pemeriksaan',
            'disetujui oleh' => 'disetujui_oleh',
            'waktu disetujui' => 'waktu_disetujui',
            'tanggal disetujui' => 'waktu_disetujui',
            'catatan persetujuan' => 'catatan_persetujuan',
            'ttd pemeriksa' => 'ttd_pemeriksa',
            'ttd diperiksa' => 'ttd_pemeriksa',
            'tanda tangan pemeriksa' => 'ttd_pemeriksa',
            'ttd penyetuju' => 'ttd_penyetuju',
            'ttd disetujui' => 'ttd_penyetuju',
            'tanda tangan penyetuju' => 'ttd_penyetuju',
        ];
    }

    /**
     * Memindai seluruh tag [...] pada file template Excel (.xlsx) dan memvalidasinya
     * terhadap System Tags serta daftar pertanyaan pada PmForm.
     *
     * @return array{
     *     detected_tags: array<int, string>,
     *     system_tags: array<int, string>,
     *     matched_fields: array<int, array{tag: string, field_key: string, field_label: string}>,
     *     unmatched: array<int, string>
     * }
     */
    public function inspect(string $xlsxPath, PmForm $form): array
    {
        if (! is_file($xlsxPath)) {
            throw new RuntimeException('File template Excel tidak ditemukan untuk dipindai.');
        }

        $reader = IOFactory::createReaderForFile($xlsxPath);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($xlsxPath);

        $rawTags = [];
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $highestRow = min($sheet->getHighestRow(), 400);
            $highestColIndex = min(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestColumn()), 60);

            for ($r = 1; $r <= $highestRow; $r++) {
                for ($c = 1; $c <= $highestColIndex; $c++) {
                    $val = $sheet->getCell([$c, $r])->getValue();
                    if (! is_string($val) || ! str_contains($val, '[')) {
                        continue;
                    }
                    if (preg_match_all('/\[([^\[\]\r\n]+)\]/', $val, $matches)) {
                        foreach ($matches[1] as $inner) {
                            $tagText = trim($inner);
                            if ($tagText !== '' && ! in_array($tagText, $rawTags, true)) {
                                $rawTags[] = $tagText;
                            }
                        }
                    }
                }
            }
        }
        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        $fieldLookup = $this->buildFieldLookup($form->normalizedSchema());
        $aliases = self::systemTagAliases();

        $systemTags = [];
        $matchedFields = [];
        $unmatched = [];

        foreach ($rawTags as $tag) {
            $canon = $this->canonicalKey($tag);
            if ($canon === '') {
                continue;
            }

            if (isset($aliases[$canon])) {
                $systemTags[] = $tag;
            } elseif (isset($fieldLookup[$canon])) {
                $matchedFields[] = [
                    'tag' => $tag,
                    'field_key' => $fieldLookup[$canon]['key'],
                    'field_label' => $fieldLookup[$canon]['label'],
                ];
            } else {
                $unmatched[] = $tag;
            }
        }

        return [
            'detected_tags' => $rawTags,
            'system_tags' => $systemTags,
            'matched_fields' => $matchedFields,
            'unmatched' => $unmatched,
        ];
    }

    /**
     * Memilih template Excel aktif terbaik untuk laporan PM:
     * 1. Template dengan `brand_filter` yang cocok dengan merek/model mesin.
     * 2. Template umum (`brand_filter` kosong/null) untuk `(pm_form_id, period)`.
     */
    public function resolveTemplateForReport(PmReport $report): ?PmExcelTemplate
    {
        if ($report->pm_excel_template_id && $report->excelTemplate) {
            return $report->excelTemplate;
        }

        $candidates = PmExcelTemplate::query()
            ->where('pm_form_id', $report->pm_form_id)
            ->where('period', $report->period)
            ->where('active', true)
            ->orderByDesc('version')
            ->orderByDesc('id')
            ->get();

        if ($candidates->isEmpty()) {
            return null;
        }

        $machineSnap = $report->machine_snapshot ?? [];
        $haystack = mb_strtolower(trim(
            ($machineSnap['brand'] ?? '').' '.($machineSnap['model'] ?? '').' '.($machineSnap['name'] ?? '').' '.($machineSnap['code'] ?? '')
        ), 'UTF-8');

        if ($haystack !== '') {
            $compactHaystack = (string) preg_replace('/[\s\-_]+/', '', $haystack);

            $brandMatched = $candidates->first(function (PmExcelTemplate $tpl) use ($haystack, $compactHaystack): bool {
                $filter = mb_strtolower(trim((string) $tpl->brand_filter), 'UTF-8');
                if ($filter === '') {
                    return false;
                }
                if (str_contains($haystack, $filter)) {
                    return true;
                }

                $compactFilter = (string) preg_replace('/[\s\-_]+/', '', $filter);

                return $compactFilter !== '' && str_contains($compactHaystack, $compactFilter);
            });

            if ($brandMatched) {
                return $brandMatched;
            }
        }

        return $candidates->first(fn (PmExcelTemplate $tpl) => trim((string) $tpl->brand_filter) === '')
            ?? $candidates->first();
    }

    /**
     * Mengisi file template `.xlsx` dengan data laporan PM + gambar tanda tangan kanvas,
     * sambil mempertahankan 100% styling, merged cell, border, dan page setup asli.
     */
    public function renderToXlsx(PmReport $report, PmExcelTemplate $template, string $outputPath): void
    {
        $sourcePath = Storage::disk('local')->path($template->file_path);
        if (! is_file($sourcePath)) {
            throw new RuntimeException("File template Excel '{$template->original_filename}' tidak ditemukan di storage.");
        }

        $spreadsheet = IOFactory::load($sourcePath);
        $valueMap = $this->buildReportValueMap($report);
        $signatureFiles = [
            'ttd pemeriksa' => $this->resolveExistingSignaturePath($report->examination_signature_path),
            'ttd diperiksa' => $this->resolveExistingSignaturePath($report->examination_signature_path),
            'tanda tangan pemeriksa' => $this->resolveExistingSignaturePath($report->examination_signature_path),
            'ttd penyetuju' => $this->resolveExistingSignaturePath($report->approval_signature_path),
            'ttd disetujui' => $this->resolveExistingSignaturePath($report->approval_signature_path),
            'tanda tangan penyetuju' => $this->resolveExistingSignaturePath($report->approval_signature_path),
        ];

        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $this->fillWorksheet($sheet, $valueMap, $signatureFiles);
        }

        $dir = dirname($outputPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
        $writer->save($outputPath);
        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);
    }

    private function fillWorksheet(Worksheet $sheet, array $valueMap, array $signatureFiles): void
    {
        $highestRow = $sheet->getHighestRow();
        $highestColIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestColumn());

        for ($r = 1; $r <= $highestRow; $r++) {
            for ($c = 1; $c <= $highestColIndex; $c++) {
                $cell = $sheet->getCell([$c, $r]);
                $val = $cell->getValue();
                if (! is_string($val) || ! str_contains($val, '[')) {
                    continue;
                }

                $coordinate = $cell->getCoordinate();
                $embeddedSig = false;

                $replaced = (string) preg_replace_callback('/\[([^\[\]\r\n]+)\]/', function (array $match) use ($sheet, $coordinate, $valueMap, $signatureFiles, &$embeddedSig): string {
                    $canon = $this->canonicalKey($match[1]);

                    if (array_key_exists($canon, $signatureFiles)) {
                        $sigPath = $signatureFiles[$canon];
                        if ($sigPath !== null && ! $embeddedSig) {
                            $this->attachSignatureDrawing($sheet, $coordinate, $sigPath);
                            $embeddedSig = true;
                        }

                        return '';
                    }

                    if (array_key_exists($canon, $valueMap)) {
                        return (string) $valueMap[$canon];
                    }

                    // Biarkan tanda kurung siku non-tag (contoh: satuan "[bar]" atau "[mm]") tetap utuh
                    return $match[0];
                }, $val);

                if ($replaced !== $val) {
                    $cell->setValue($replaced);
                }
            }
        }
    }

    private function attachSignatureDrawing(Worksheet $sheet, string $coordinate, string $pngPath): void
    {
        $drawing = new Drawing();
        $drawing->setName('Tanda Tangan');
        $drawing->setPath($pngPath);
        $drawing->setCoordinates($coordinate);
        $drawing->setHeight(46);
        $drawing->setOffsetX(4);
        $drawing->setOffsetY(4);
        $drawing->setWorksheet($sheet);
    }

    private function resolveExistingSignaturePath(?string $relativePath): ?string
    {
        if (! $relativePath) {
            return null;
        }
        $full = Storage::disk('local')->path($relativePath);

        return is_file($full) ? $full : null;
    }

    /**
     * Membangun kamus lengkap canonicalKey => nilai teks untuk pengisian template.
     *
     * @return array<string, string>
     */
    private function buildReportValueMap(PmReport $report): array
    {
        $m = $report->machine_snapshot ?? [];
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $execTimestamp = $report->submitted_at ?? $report->created_at;
        $startedAt = $report->created_at ? $report->created_at->copy()->timezone($tz) : null;
        $finishedAt = $report->submitted_at ? $report->submitted_at->copy()->timezone($tz) : null;

        $systemValues = [
            'id_laporan' => (string) $report->report_code,
            'tanggal_pemeriksaan' => $execTimestamp
                ? $execTimestamp->copy()->timezone($tz)->format('d/m/Y')
                : ($report->inspection_date ? $report->inspection_date->format('d/m/Y') : ''),
            'waktu_mulai' => $startedAt ? $startedAt->format('H:i') : '',
            'waktu_selesai' => $finishedAt ? $finishedAt->format('H:i') : '',
            'waktu_submit' => $finishedAt ? $finishedAt->format('d/m/Y H:i') : '',
            'periode' => $report->periodLabel(),
            'nama_mesin' => (string) ($m['name'] ?? $report->machine?->name ?? ''),
            'no_mesin' => (string) ($m['code'] ?? $report->machine?->code ?? ''),
            'merek_mesin' => (string) ($m['brand'] ?? $report->machine?->brand ?? '-'),
            'model' => (string) ($m['model'] ?? $report->machine?->model ?? '-'),
            'nomor_seri' => (string) ($m['serial_number'] ?? $report->machine?->serial_number ?? '-'),
            'nomor_aset' => (string) ($m['asset_number'] ?? $report->machine?->asset_number ?? '-'),
            'lokasi' => (string) ($report->location_snapshot ?? $m['location'] ?? ''),
            'area' => (string) ($m['area'] ?? $report->machine?->location?->area ?? ''),
            'catatan' => (string) ($report->notes ?? ''),
            'dibuat_oleh' => (string) ($report->created_by_name ?? $report->creator?->name ?? ''),
            'diperiksa_oleh' => (string) ($report->examined_by_name ?? ''),
            'waktu_diperiksa' => $report->examined_at ? $report->examined_at->format('d/m/Y H:i') : '',
            'catatan_pemeriksaan' => (string) ($report->examination_note ?? ''),
            'disetujui_oleh' => (string) ($report->approved_by_name ?? ''),
            'waktu_disetujui' => $report->approved_at ? $report->approved_at->format('d/m/Y H:i') : '',
            'catatan_persetujuan' => (string) ($report->approval_note ?? ''),
        ];

        $map = [];
        foreach (self::systemTagAliases() as $alias => $canonicalSystemKey) {
            if (array_key_exists($canonicalSystemKey, $systemValues)) {
                $map[$alias] = $systemValues[$canonicalSystemKey];
            }
        }

        $fields = $report->form_snapshot['fields'] ?? [];
        $answers = $report->answers ?? [];
        $groupedNotes = [];

        foreach ($fields as $field) {
            $key = $field['key'] ?? '';
            if ($key === '') {
                continue;
            }
            $entry = $answers[$key] ?? [];
            $rawVal = is_array($entry) ? (string) ($entry['value'] ?? '') : (string) $entry;
            $noteVal = is_array($entry) ? trim((string) ($entry['note'] ?? '')) : '';

            $displayVal = $rawVal;
            if (($field['type'] ?? '') === 'number' && $rawVal !== '' && ! empty($field['unit'])) {
                $displayVal = trim($rawVal.' '.$field['unit']);
            }

            $candidates = array_unique(array_filter([
                $this->canonicalKey((string) ($field['excel_tag'] ?? '')),
                $this->canonicalKey((string) ($field['label'] ?? '')),
                $this->canonicalKey($key),
            ]));

            foreach ($candidates as $c) {
                $map[$c] = $displayVal;
                $map[$c.' catatan'] = $noteVal;
            }

            $noteTag = trim((string) ($field['note_tag'] ?? ''));
            if ($noteTag !== '') {
                $noteCanon = $this->canonicalKey($noteTag);
                if ($noteCanon !== '') {
                    if (! array_key_exists($noteCanon, $groupedNotes)) {
                        $groupedNotes[$noteCanon] = [];
                    }
                    if ($noteVal !== '' && ! in_array($noteVal, $groupedNotes[$noteCanon], true)) {
                        $groupedNotes[$noteCanon][] = $noteVal;
                    }
                }
            }
        }

        foreach ($groupedNotes as $noteCanon => $notesList) {
            $map[$noteCanon] = implode('; ', $notesList);
        }

        return $map;
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @return array<string, array{key: string, label: string}>
     */
    private function buildFieldLookup(array $fields): array
    {
        $lookup = [];
        foreach ($fields as $field) {
            $info = [
                'key' => (string) ($field['key'] ?? ''),
                'label' => (string) ($field['label'] ?? ''),
            ];
            $candidates = array_unique(array_filter([
                $this->canonicalKey((string) ($field['excel_tag'] ?? '')),
                $this->canonicalKey((string) ($field['label'] ?? '')),
                $this->canonicalKey((string) ($field['key'] ?? '')),
            ]));

            foreach ($candidates as $c) {
                $lookup[$c] = $info;
                $lookup[$c.' catatan'] = $info;
            }

            $noteTag = trim((string) ($field['note_tag'] ?? ''));
            if ($noteTag !== '') {
                $noteCanon = $this->canonicalKey($noteTag);
                if ($noteCanon !== '') {
                    $lookup[$noteCanon] = $info;
                }
            }
        }

        return $lookup;
    }

    private function canonicalKey(string $text): string
    {
        $clean = PmFormSchema::cleanTag($text);
        $clean = str_replace(['_', '-'], ' ', $clean);
        $clean = (string) preg_replace('/\s+/', ' ', $clean);

        return trim($clean);
    }
}
