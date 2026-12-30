<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Machine;
use App\Models\PmForm;
use App\Models\PmReport;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PmApprovalService
{
    public function __construct(
        private readonly PmSignatureStorage $signatureStorage,
        private readonly PmDocumentGeneratorService $documentGenerator,
        private readonly PmScheduleService $scheduleService
    ) {}

    /**
     * Membuat Draft Laporan PM baru dengan mengunci snapshot mesin & struktur pertanyaan form.
     */
    public function createDraft(
        Machine $machine,
        PmForm $form,
        string $period,
        ?string $inspectionDate,
        User $actor
    ): PmReport {
        $machine->loadMissing(['location']);
        $fields = $form->fieldsForPeriod($period);
        if ($fields === []) {
            throw ValidationException::withMessages([
                'period' => "Form \"{$form->name}\" tidak memiliki item pemeriksaan aktif untuk periode ini.",
            ]);
        }

        $effectiveDate = $inspectionDate ?: now()->toDateString();

        return DB::transaction(function () use ($machine, $form, $period, $effectiveDate, $actor, $fields) {
            $reportCode = $this->generateReportCode((int) $machine->branch_id);

            $report = PmReport::create([
                'branch_id' => $machine->branch_id,
                'report_code' => $reportCode,
                'machine_id' => $machine->id,
                'pm_form_id' => $form->id,
                'period' => $period,
                'inspection_date' => $effectiveDate,
                'location_snapshot' => $machine->location?->name,
                'machine_snapshot' => [
                    'id' => $machine->id,
                    'code' => $machine->code,
                    'name' => $machine->name,
                    'brand' => $machine->brand,
                    'model' => $machine->model,
                    'serial_number' => $machine->serial_number,
                    'asset_number' => $machine->asset_number,
                    'area' => $machine->location?->area,
                    'location' => $machine->location?->name,
                ],
                'form_snapshot' => [
                    'id' => $form->id,
                    'code' => $form->code,
                    'name' => $form->name,
                    'period' => $period,
                    'fields' => $fields,
                ],
                'answers' => [],
                'photos' => [],
                'status' => PmReport::STATUS_DRAFT,
                'created_by' => $actor->id,
                'created_by_name' => $actor->name,
                'output_status' => PmReport::OUTPUT_NOT_READY,
            ]);

            ActivityLog::record($report, 'pm_draft_created', [
                'report_code' => $report->report_code,
                'machine_code' => $machine->code,
                'form_name' => $form->name,
                'period' => $period,
            ]);

            return $report;
        });
    }

    /**
     * Menyimpan draft jawaban atau mengirim (submit) laporan ke antrean Pemeriksaan (Tahap 1).
     *
     * @param  array<string, mixed>  $rawAnswers
     * @param  array<string, UploadedFile>  $uploadedPhotos
     */
    public function saveAnswers(
        PmReport $report,
        array $rawAnswers,
        array $uploadedPhotos,
        ?string $notes,
        string $action,
        User $actor
    ): PmReport {
        return DB::transaction(function () use ($report, $rawAnswers, $uploadedPhotos, $notes, $action, $actor) {
            /** @var PmReport $locked */
            $locked = PmReport::whereKey($report->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isEditable()) {
                throw ValidationException::withMessages([
                    'status' => 'Laporan ini sudah terkunci dan tidak dapat diubah lagi.',
                ]);
            }

            $fields = $locked->form_snapshot['fields'] ?? [];
            $existingPhotos = is_array($locked->photos) ? $locked->photos : [];
            $strictSubmit = $action === 'submit';

            $cleanAnswers = PmFormSchema::validateAnswers(
                $fields,
                $rawAnswers,
                $strictSubmit,
                $existingPhotos,
                $uploadedPhotos
            );

            $photos = $existingPhotos;
            foreach ($uploadedPhotos as $fieldKey => $file) {
                if (! $file instanceof UploadedFile || ! $file->isValid()) {
                    continue;
                }
                $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg');
                if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                    $ext = 'jpg';
                }
                $safeKey = Str::slug((string) $fieldKey, '_') ?: 'item';
                $path = "pm-photos/{$locked->id}/{$safeKey}_".Str::random(6).".{$ext}";
                Storage::disk('local')->put($path, file_get_contents($file->getRealPath()));
                $photos[$fieldKey] = $path;
            }

            $updates = [
                'answers' => $cleanAnswers,
                'photos' => $photos,
                'notes' => trim((string) $notes) !== '' ? trim((string) $notes) : null,
            ];

            if ($strictSubmit) {
                $submittedAt = now();
                $updates['status'] = PmReport::STATUS_WAITING_EXAMINATION;
                $updates['submitted_at'] = $submittedAt;
                $updates['inspection_date'] = $submittedAt->toDateString();
            }

            $locked->forceFill($updates)->save();

            if ($strictSubmit) {
                $this->scheduleService->advanceOnSubmit($locked);
            }

            ActivityLog::record($locked, $strictSubmit ? 'pm_report_submitted' : 'pm_draft_saved', [
                'report_code' => $locked->report_code,
                'actor' => $actor->name,
                'has_ng' => $locked->hasNg(),
            ]);

            return $locked->fresh();
        });
    }

    /**
     * Approval Tahap 1 — Pemeriksaan Laporan (`pm.examine`).
     * Keputusan: `pass` (Lolos -> Menunggu Persetujuan, WAJIB TTD kanvas) atau `reject` (Ditolak permanen).
     */
    public function examine(
        PmReport $report,
        User $actor,
        string $decision,
        ?string $note,
        ?string $signatureDataUrl
    ): PmReport {
        $isPass = in_array($decision, ['pass', 'lolos', 'approve'], true);
        $isReject = in_array($decision, ['reject', 'tolak'], true);
        if (! $isPass && ! $isReject) {
            throw ValidationException::withMessages(['decision' => 'Keputusan pemeriksaan tidak valid.']);
        }

        $cleanNote = trim((string) $note);
        if ($isReject && $cleanNote === '') {
            throw ValidationException::withMessages(['note' => 'Alasan penolakan wajib diisi.']);
        }

        return DB::transaction(function () use ($report, $actor, $isPass, $cleanNote, $signatureDataUrl) {
            /** @var PmReport $locked */
            $locked = PmReport::whereKey($report->id)->lockForUpdate()->firstOrFail();

            if ($locked->isFinal()) {
                throw ValidationException::withMessages(['status' => 'Laporan sudah final dan tidak dapat diubah.']);
            }
            if ($locked->status !== PmReport::STATUS_WAITING_EXAMINATION) {
                throw ValidationException::withMessages([
                    'status' => "Tahap Pemeriksaan tidak dapat diproses. Status saat ini: {$locked->statusLabel()}.",
                ]);
            }

            $sigPath = null;
            if ($isPass && config('pm.require_approval_signature', true)) {
                $sigPath = $this->signatureStorage->store($locked, 'examination', $signatureDataUrl, 'signature');
            } elseif (trim((string) $signatureDataUrl) !== '') {
                $sigPath = $this->signatureStorage->store($locked, 'examination', $signatureDataUrl, 'signature');
            }

            $locked->forceFill([
                'examined_by' => $actor->id,
                'examined_by_name' => $actor->name,
                'examined_at' => now(),
                'examination_note' => $cleanNote !== '' ? $cleanNote : null,
                'examination_signature_path' => $sigPath,
                'status' => $isPass ? PmReport::STATUS_WAITING_APPROVAL : PmReport::STATUS_REJECTED_EXAMINATION,
                'output_status' => PmReport::OUTPUT_NOT_READY,
            ])->save();

            if (! $isPass) {
                $this->scheduleService->revertOnReject($locked);
            }

            ActivityLog::record($locked, $isPass ? 'pm_examination_passed' : 'pm_examination_rejected', [
                'report_code' => $locked->report_code,
                'actor' => $actor->name,
                'note' => $cleanNote,
            ]);

            return $locked->fresh();
        });
    }

    /**
     * Approval Tahap 2 — Persetujuan Final (`pm.approve`).
     * Keputusan: `approve` (Disetujui + WAJIB TTD kanvas + Finalize Dokumen) atau `reject` (Ditolak permanen).
     */
    public function approve(
        PmReport $report,
        User $actor,
        string $decision,
        ?string $note,
        ?string $signatureDataUrl
    ): PmReport {
        $isApprove = in_array($decision, ['approve', 'lolos', 'setujui'], true);
        $isReject = in_array($decision, ['reject', 'tolak'], true);
        if (! $isApprove && ! $isReject) {
            throw ValidationException::withMessages(['decision' => 'Keputusan persetujuan tidak valid.']);
        }

        $cleanNote = trim((string) $note);
        if ($isReject && $cleanNote === '') {
            throw ValidationException::withMessages(['note' => 'Alasan penolakan wajib diisi.']);
        }

        $updated = DB::transaction(function () use ($report, $actor, $isApprove, $cleanNote, $signatureDataUrl) {
            /** @var PmReport $locked */
            $locked = PmReport::whereKey($report->id)->lockForUpdate()->firstOrFail();

            if ($locked->isFinal()) {
                throw ValidationException::withMessages(['status' => 'Laporan sudah final dan tidak dapat diubah.']);
            }
            if ($locked->status !== PmReport::STATUS_WAITING_APPROVAL) {
                throw ValidationException::withMessages([
                    'status' => "Tahap Persetujuan tidak dapat diproses. Status saat ini: {$locked->statusLabel()}.",
                ]);
            }
            if (! $locked->examined_by) {
                throw ValidationException::withMessages([
                    'status' => 'Pemeriksaan Tahap 1 harus diselesaikan terlebih dahulu.',
                ]);
            }

            $sigPath = null;
            if ($isApprove && config('pm.require_approval_signature', true)) {
                $sigPath = $this->signatureStorage->store($locked, 'approval', $signatureDataUrl, 'signature');
            } elseif (trim((string) $signatureDataUrl) !== '') {
                $sigPath = $this->signatureStorage->store($locked, 'approval', $signatureDataUrl, 'signature');
            }

            $locked->forceFill([
                'approved_by' => $actor->id,
                'approved_by_name' => $actor->name,
                'approved_at' => now(),
                'approval_note' => $cleanNote !== '' ? $cleanNote : null,
                'approval_signature_path' => $sigPath,
                'status' => $isApprove ? PmReport::STATUS_APPROVED : PmReport::STATUS_REJECTED_APPROVAL,
            ])->save();

            if (! $isApprove) {
                $this->scheduleService->revertOnReject($locked);
            }

            ActivityLog::record($locked, $isApprove ? 'pm_approval_approved' : 'pm_approval_rejected', [
                'report_code' => $locked->report_code,
                'actor' => $actor->name,
                'note' => $cleanNote,
            ]);

            return $locked->fresh(['machine', 'pmForm', 'excelTemplate', 'creator']);
        });

        // Generate arsip final XLSX / PDF di luar lock transaksi DB agar tidak menahan koneksi
        if ($isApprove) {
            return $this->documentGenerator->finalize($updated);
        }

        return $updated;
    }

    public function markPrinted(PmReport $report, User $actor, string $format): PmReport
    {
        $report->forceFill([
            'printed_at' => now(),
            'printed_by' => $actor->id,
            'print_count' => (int) $report->print_count + 1,
        ])->save();

        ActivityLog::record($report, 'pm_report_downloaded', [
            'report_code' => $report->report_code,
            'format' => $format,
            'print_count' => $report->print_count,
        ]);

        return $report->fresh();
    }

    private function generateReportCode(int $branchId): string
    {
        $prefix = 'LAP-'.now()->format('Ymd').'-';
        $latest = PmReport::query()
            ->where('branch_id', $branchId)
            ->where('report_code', 'like', $prefix.'%')
            ->orderByDesc('report_code')
            ->value('report_code');

        $seq = 1;
        if (is_string($latest) && preg_match('/(\d+)$/', $latest, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        $candidate = $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
        while (PmReport::where('report_code', $candidate)->exists()) {
            $seq++;
            $candidate = $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }
}
