<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\PmReport;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;
use ZipArchive;

class PmDocumentGeneratorService
{
    public function __construct(
        private readonly PmExcelTemplateService $templateService
    ) {}

    /**
     * Deteksi binary LibreOffice (`soffice`) secara otomatis untuk konversi .xlsx -> .pdf offline.
     */
    public function detectSofficeBinary(): ?string
    {
        $configured = trim((string) config('pm.soffice_path', ''));
        if ($configured !== '') {
            return is_file($configured) ? $configured : null;
        }

        $candidates = DIRECTORY_SEPARATOR === '\\'
            ? [
                'C:\\Program Files\\LibreOffice\\program\\soffice.exe',
                'C:\\Program Files (x86)\\LibreOffice\\program\\soffice.exe',
            ]
            : [
                '/usr/bin/soffice',
                '/usr/bin/libreoffice',
                '/usr/local/bin/soffice',
            ];

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    public function isPdfEngineAvailable(): bool
    {
        return $this->detectSofficeBinary() !== null;
    }

    /**
     * Menghasilkan Draft Preview sementara (PDF bila LibreOffice tersedia, atau fallback XLSX).
     *
     * @return array{format: 'pdf'|'xlsx', path: string, filename: string, template_name: string}
     */
    public function generateDraft(PmReport $report): array
    {
        $this->cleanupExpiredTempFiles();

        $template = $this->templateService->resolveTemplateForReport($report);
        if (! $template) {
            throw new RuntimeException(
                "Belum ada template Excel (.xlsx) aktif untuk form \"{$report->pmForm?->name}\" periode {$report->periodLabel()}."
            );
        }

        $tempDir = Storage::disk('local')->path('pm-temp');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0775, true);
        }

        $baseName = 'DRAFT_'.$this->safeFilename($report->report_code).'_'.Str::random(6);
        $xlsxPath = $tempDir.DIRECTORY_SEPARATOR.$baseName.'.xlsx';
        $this->templateService->renderToXlsx($report, $template, $xlsxPath);

        $pdfPath = $this->tryConvertXlsxToPdf($xlsxPath, $tempDir);
        if ($pdfPath !== null && is_file($pdfPath)) {
            @unlink($xlsxPath);

            return [
                'format' => 'pdf',
                'path' => $pdfPath,
                'filename' => "DRAFT - {$report->report_code}.pdf",
                'template_name' => $template->name.' (v'.$template->version.')',
            ];
        }

        return [
            'format' => 'xlsx',
            'path' => $xlsxPath,
            'filename' => "DRAFT - {$report->report_code}.xlsx",
            'template_name' => $template->name.' (v'.$template->version.')',
        ];
    }

    /**
     * Mengunci dan menyimpan arsip dokumen final (XLSX + PDF jika LibreOffice tersedia)
     * saat laporan disetujui pada Tahap 2 (Persetujuan).
     */
    public function finalize(PmReport $report): PmReport
    {
        $template = $this->templateService->resolveTemplateForReport($report);
        if (! $template) {
            $report->forceFill([
                'output_status' => PmReport::OUTPUT_NOT_READY,
                'output_error' => "Belum ada template Excel (.xlsx) aktif untuk form \"{$report->pmForm?->name}\" periode {$report->periodLabel()}. Upload template lalu klik Generate Ulang Dokumen.",
            ])->save();

            return $report;
        }

        $year = $report->inspection_date ? $report->inspection_date->format('Y') : now()->format('Y');
        $month = $report->inspection_date ? $report->inspection_date->format('m') : now()->format('m');
        $relDir = "pm-reports/{$year}/{$month}";
        $absDir = Storage::disk('local')->path($relDir);
        if (! is_dir($absDir)) {
            mkdir($absDir, 0775, true);
        }

        $safeCode = $this->safeFilename($report->report_code);
        $relXlsx = "{$relDir}/{$safeCode}.xlsx";
        $absXlsx = Storage::disk('local')->path($relXlsx);

        try {
            $this->templateService->renderToXlsx($report, $template, $absXlsx);

            $relPdf = null;
            $outputStatus = PmReport::OUTPUT_READY_XLSX;

            $absPdf = $this->tryConvertXlsxToPdf($absXlsx, $absDir);
            if ($absPdf !== null && is_file($absPdf)) {
                $relPdf = "{$relDir}/".basename($absPdf);
                $outputStatus = PmReport::OUTPUT_READY_PDF;
            }

            $report->forceFill([
                'pm_excel_template_id' => $template->id,
                'final_xlsx_path' => $relXlsx,
                'final_pdf_path' => $relPdf,
                'output_status' => $outputStatus,
                'output_error' => null,
            ])->save();
        } catch (\Throwable $e) {
            Log::error('Gagal generate dokumen final PM', [
                'report_id' => $report->id,
                'error' => $e->getMessage(),
            ]);

            $report->forceFill([
                'pm_excel_template_id' => $template->id,
                'output_status' => PmReport::OUTPUT_FAILED,
                'output_error' => $e->getMessage(),
            ])->save();
        }

        return $report->fresh();
    }

    /**
     * Mengemas beberapa laporan PM final menjadi satu berkas ZIP (menggunakan ZipArchive bawaan PHP)
     * dan menandai seluruh laporan terpilih sebagai sudah dicetak/diunduh.
     *
     * @param  Collection<int, PmReport>  $reports
     * @return array{path: string, filename: string, count: int}
     */
    public function buildBatchZip(Collection $reports, User $actor): array
    {
        $maxBatch = max(1, (int) config('pm.max_batch_zip', 100));
        if ($reports->isEmpty()) {
            throw new RuntimeException('Pilih minimal 1 laporan final untuk diunduh.');
        }
        if ($reports->count() > $maxBatch) {
            throw new RuntimeException("Maksimal {$maxBatch} laporan per sekali unduh Batch ZIP.");
        }
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP ZipArchive tidak tersedia di server.');
        }

        $this->cleanupExpiredTempFiles();

        $tempDir = Storage::disk('local')->path('pm-temp');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0775, true);
        }

        $zipFilename = 'Laporan_PM_'.now()->format('Ymd_His').'.zip';
        $zipPath = $tempDir.DIRECTORY_SEPARATOR.'BATCH_'.Str::random(8).'.zip';

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat arsip ZIP sementara.');
        }

        $addedIds = [];
        try {
            foreach ($reports as $report) {
                if (! $report->isFinal()) {
                    throw new RuntimeException("Laporan {$report->report_code} belum berstatus Disetujui.");
                }

                $filePath = null;
                $ext = null;
                if ($report->final_pdf_path && Storage::disk('local')->exists($report->final_pdf_path)) {
                    $filePath = Storage::disk('local')->path($report->final_pdf_path);
                    $ext = 'pdf';
                } elseif ($report->final_xlsx_path && Storage::disk('local')->exists($report->final_xlsx_path)) {
                    $filePath = Storage::disk('local')->path($report->final_xlsx_path);
                    $ext = 'xlsx';
                }

                if ($filePath === null || $ext === null) {
                    throw new RuntimeException("Dokumen final untuk {$report->report_code} belum tersedia.");
                }

                $machineSnap = $report->machine_snapshot ?? [];
                $entryName = $this->safeFilename(implode(' - ', array_filter([
                    $report->report_code,
                    $machineSnap['name'] ?? $report->machine?->name,
                    $machineSnap['code'] ?? $report->machine?->code,
                    $report->periodLabel(),
                ]))).'.'.$ext;

                $zip->addFile($filePath, $entryName);
                $addedIds[] = $report->id;
            }
        } finally {
            $zip->close();
        }

        DB::transaction(function () use ($reports, $actor, $zipFilename) {
            $now = now();
            foreach ($reports as $report) {
                $report->forceFill([
                    'printed_at' => $now,
                    'printed_by' => $actor->id,
                    'print_count' => (int) $report->print_count + 1,
                ])->save();

                ActivityLog::record($report, 'pm_report_batch_exported', [
                    'zip_filename' => $zipFilename,
                    'print_count' => $report->print_count,
                ]);
            }
        });

        return [
            'path' => $zipPath,
            'filename' => $zipFilename,
            'count' => count($addedIds),
        ];
    }

    /**
     * Konversi XLSX -> PDF via LibreOffice Headless dengan profil sementara terisolasi.
     * Mengembalikan null jika LibreOffice belum terpasang atau gagal konversi.
     */
    public function tryConvertXlsxToPdf(string $xlsxPath, string $outputDir): ?string
    {
        $binary = $this->detectSofficeBinary();
        if ($binary === null) {
            return null;
        }

        $profileDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hpk_lo_'.Str::random(10);
        if (! is_dir($profileDir)) {
            @mkdir($profileDir, 0775, true);
        }

        $profileUrl = 'file:///'.ltrim(str_replace('\\', '/', $profileDir), '/');
        $process = new Process([
            $binary,
            '--headless',
            '--nologo',
            '--nofirststartwizard',
            '--norestore',
            "-env:UserInstallation={$profileUrl}",
            '--convert-to',
            'pdf',
            '--outdir',
            $outputDir,
            $xlsxPath,
        ]);
        $process->setTimeout(max(10, (int) config('pm.soffice_timeout', 45)));

        try {
            $process->run();
            $expectedPdf = $outputDir.DIRECTORY_SEPARATOR.pathinfo($xlsxPath, PATHINFO_FILENAME).'.pdf';

            if ($process->isSuccessful() && is_file($expectedPdf) && filesize($expectedPdf) > 0) {
                return $expectedPdf;
            }

            Log::warning('Konversi LibreOffice XLSX -> PDF gagal, fallback ke XLSX.', [
                'exit_code' => $process->getExitCode(),
                'error_output' => Str::limit($process->getErrorOutput(), 500),
            ]);

            return null;
        } catch (\Throwable $e) {
            Log::warning('Exception konversi LibreOffice XLSX -> PDF, fallback ke XLSX.', [
                'error' => $e->getMessage(),
            ]);

            return null;
        } finally {
            $this->deleteDirectoryQuietly($profileDir);
        }
    }

    public function cleanupExpiredTempFiles(): void
    {
        $tempDir = Storage::disk('local')->path('pm-temp');
        if (! is_dir($tempDir)) {
            return;
        }

        $ttlSeconds = max(5, (int) config('pm.temp_ttl_minutes', 60)) * 60;
        $cutoff = time() - $ttlSeconds;

        foreach (glob($tempDir.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
            if (is_file($file) && (@filemtime($file) ?: time()) < $cutoff) {
                @unlink($file);
            }
        }
    }

    public function safeFilename(string $value): string
    {
        $clean = (string) preg_replace('/[\\\\\/:*?"<>|]+/', '_', $value);
        $clean = (string) preg_replace('/\s+/', ' ', trim($clean));

        return Str::limit($clean !== '' ? $clean : 'laporan_pm', 120, '');
    }

    private function deleteDirectoryQuietly(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }
}
