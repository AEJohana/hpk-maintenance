<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Machine;
use App\Models\PmForm;
use App\Models\PmReport;
use App\Services\Access;
use App\Services\PmApprovalService;
use App\Services\PmDocumentGeneratorService;
use App\Services\PmExcelTemplateService;
use App\Services\PmQrResolverService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;

class PmReportController extends Controller
{
    public function index(Request $request, PmDocumentGeneratorService $documentGenerator)
    {
        Access::require('pm.view');

        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_merge(['waiting_all', 'rejected_all'], array_keys(PmReport::statusLabels())))],
            'period' => ['nullable', Rule::in(array_keys(config('pm.periods', [])))],
            'print_status' => ['nullable', Rule::in(['printed', 'unprinted'])],
            'pm_form_id' => ['nullable', 'integer', 'exists:'.(new PmForm)->getTable().',id'],
            'q' => 'nullable|string|max:120',
        ]);

        $baseQuery = Access::scope(PmReport::query());

        $statRow = (clone $baseQuery)->selectRaw(
            'COUNT(*) as total, '
            .'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as draft, '
            .'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as waiting_examination, '
            .'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as waiting_approval, '
            .'SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) as rejected, '
            .'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as approved, '
            .'SUM(CASE WHEN status = ? AND print_count = 0 THEN 1 ELSE 0 END) as approved_unprinted, '
            .'SUM(CASE WHEN status = ? AND print_count > 0 THEN 1 ELSE 0 END) as approved_printed',
            [
                PmReport::STATUS_DRAFT,
                PmReport::STATUS_WAITING_EXAMINATION,
                PmReport::STATUS_WAITING_APPROVAL,
                PmReport::STATUS_REJECTED_EXAMINATION,
                PmReport::STATUS_REJECTED_APPROVAL,
                PmReport::STATUS_APPROVED,
                PmReport::STATUS_APPROVED,
                PmReport::STATUS_APPROVED,
            ]
        )->first();

        $stats = [
            'total' => (int) ($statRow->total ?? 0),
            'draft' => (int) ($statRow->draft ?? 0),
            'waiting_examination' => (int) ($statRow->waiting_examination ?? 0),
            'waiting_approval' => (int) ($statRow->waiting_approval ?? 0),
            'rejected' => (int) ($statRow->rejected ?? 0),
            'approved' => (int) ($statRow->approved ?? 0),
            'approved_unprinted' => (int) ($statRow->approved_unprinted ?? 0),
            'approved_printed' => (int) ($statRow->approved_printed ?? 0),
        ];

        $query = (clone $baseQuery)->with(['machine:id,code,name,brand', 'pmForm:id,name', 'creator:id,name']);

        if (! empty($filters['status'])) {
            if ($filters['status'] === 'waiting_all') {
                $query->whereIn('status', [PmReport::STATUS_WAITING_EXAMINATION, PmReport::STATUS_WAITING_APPROVAL]);
            } elseif ($filters['status'] === 'rejected_all') {
                $query->whereIn('status', [PmReport::STATUS_REJECTED_EXAMINATION, PmReport::STATUS_REJECTED_APPROVAL]);
            } else {
                $query->where('status', $filters['status']);
            }
        }
        if (! empty($filters['period'])) {
            $query->where('period', $filters['period']);
        }
        if (! empty($filters['print_status'])) {
            if ($filters['print_status'] === 'printed') {
                $query->where('status', PmReport::STATUS_APPROVED)->where('print_count', '>', 0);
            } else {
                $query->where('status', PmReport::STATUS_APPROVED)->where('print_count', 0);
            }
        }
        if (! empty($filters['pm_form_id'])) {
            $query->where('pm_form_id', (int) $filters['pm_form_id']);
        }
        if (! empty($filters['q'])) {
            $term = trim($filters['q']);
            $query->where(function ($sq) use ($term) {
                $sq->where('report_code', 'like', "%{$term}%")
                    ->orWhere('location_snapshot', 'like', "%{$term}%")
                    ->orWhere('created_by_name', 'like', "%{$term}%")
                    ->orWhereHas('machine', fn ($mq) => $mq->where('code', 'like', "%{$term}%")->orWhere('name', 'like', "%{$term}%"))
                    ->orWhereHas('pmForm', fn ($fq) => $fq->where('name', 'like', "%{$term}%"));
            });
        }

        $reports = $query->orderByDesc('id')->paginate(20)->withQueryString();
        $forms = Access::scope(PmForm::query())->where('active', true)->orderBy('name')->get(['id', 'name']);
        $periods = config('pm.periods', []);
        $pdfEngineReady = $documentGenerator->isPdfEngineAvailable();

        return view('pm.index', compact('reports', 'stats', 'filters', 'forms', 'periods', 'pdfEngineReady'));
    }

    public function scanPage(Request $request)
    {
        Access::require('pm.scan');

        $scanned = $request->session()->get('pm_scanned_machine');
        $scannedMachine = null;
        $availableForms = collect();

        if (is_array($scanned) && ! empty($scanned['machine_id'])) {
            $scannedAt = (int) ($scanned['scanned_at'] ?? 0);
            if ($scannedAt > 0 && (time() - $scannedAt) <= 1800) {
                $scannedMachine = Access::scope(Machine::query())
                    ->with(['location:id,name,area'])
                    ->find($scanned['machine_id']);

                if ($scannedMachine && ! empty($scanned['form_ids'])) {
                    $orderedIds = array_map('intval', (array) $scanned['form_ids']);
                    $formsMap = Access::scope(PmForm::query())
                        ->whereIn('id', $orderedIds)
                        ->where('active', true)
                        ->get()
                        ->keyBy('id');

                    $availableForms = collect($orderedIds)
                        ->map(fn (int $id) => $formsMap->get($id))
                        ->filter()
                        ->values();
                }
            } else {
                $request->session()->forget('pm_scanned_machine');
                $scanned = null;
            }
        }

        $periods = config('pm.periods', []);

        return view('pm.scan', compact('scanned', 'scannedMachine', 'availableForms', 'periods'));
    }

    public function resolveScan(Request $request, PmQrResolverService $resolver)
    {
        Access::require('pm.scan');

        $data = $request->validate([
            'code' => 'required|string|max:255',
            'lookup' => 'required|in:qr',
        ], [
            'lookup.in' => 'Input kode mesin manual tidak diizinkan. Pemeriksaan PM wajib melalui scan QR code.',
        ]);

        $qrCode = trim($data['code']);
        $machine = $resolver->resolveMachine($qrCode);
        if (! $machine) {
            return redirect()->route('pm.scan')->withErrors([
                'code' => 'QR Code mesin belum terdaftar atau tidak valid pada master mesin.',
            ]);
        }

        if (! $machine->active) {
            return redirect()->route('pm.scan')->withErrors([
                'code' => "Mesin {$machine->name} ({$machine->code}) berstatus nonaktif dan tidak dapat dilakukan PM.",
            ]);
        }

        $formHint = $resolver->extractFormHint($qrCode, $machine);
        $forms = $resolver->resolveFormsForMachine($machine, $formHint);

        if ($forms->isEmpty()) {
            return redirect()->route('pm.scan')->withErrors([
                'code' => "Mesin {$machine->name} ({$machine->code}) belum terhubung ke Form Preventive Maintenance. Hubungi Admin untuk menetapkan form di menu Form & Template PM.",
            ]);
        }

        $request->session()->put('pm_scanned_machine', [
            'machine_id' => $machine->id,
            'qr_code' => $qrCode,
            'form_hint' => $formHint,
            'form_ids' => $forms->pluck('id')->all(),
            'scanned_at' => time(),
        ]);

        return redirect()->route('pm.scan')->with('success', "QR terdeteksi: {$machine->name} ({$machine->code}). Pilih form & periode PM lalu mulai pemeriksaan.");
    }

    public function clearScan(Request $request)
    {
        Access::require('pm.scan');
        $request->session()->forget('pm_scanned_machine');

        return redirect()->route('pm.scan');
    }

    public function store(Request $request, PmApprovalService $approvalService)
    {
        Access::require('pm.create');

        $periods = array_keys(config('pm.periods', []));
        $data = $request->validate([
            'machine_id' => ['required', 'integer', 'exists:'.(new Machine)->getTable().',id'],
            'pm_form_id' => ['required', 'integer', 'exists:'.(new PmForm)->getTable().',id'],
            'period' => ['required', Rule::in($periods)],
        ]);

        if (! config('pm.allow_manual_machine_select', false)) {
            $scanned = $request->session()->get('pm_scanned_machine');
            $validScan = is_array($scanned)
                && (int) ($scanned['machine_id'] ?? 0) === (int) $data['machine_id']
                && (time() - (int) ($scanned['scanned_at'] ?? 0)) <= 1800;

            if (! $validScan) {
                return redirect()->route('pm.scan')->withErrors([
                    'code' => 'Sesi scan QR tidak valid atau sudah kedaluwarsa. Silakan pindai ulang QR mesin.',
                ]);
            }
        }

        $machine = Machine::findOrFail($data['machine_id']);
        $form = PmForm::findOrFail($data['pm_form_id']);
        Access::object($machine);
        Access::object($form);

        abort_unless($machine->active && $form->active, 422, 'Mesin atau form PM tidak aktif.');

        if (! in_array($data['period'], $form->supportedPeriodsList(), true)) {
            return back()->withErrors(['period' => 'Periode yang dipilih tidak tersedia pada form ini.']);
        }

        $report = $approvalService->createDraft(
            $machine,
            $form,
            $data['period'],
            now()->toDateString(),
            auth()->user()
        );

        $request->session()->forget('pm_scanned_machine');

        return redirect()->route('pm.show', $report)
            ->with('success', "Draft laporan PM {$report->report_code} berhasil dibuat. Silakan isi hasil pemeriksaan.");
    }

    public function show(
        PmReport $pmReport,
        PmExcelTemplateService $templateService,
        PmDocumentGeneratorService $documentGenerator
    ) {
        Access::require('pm.view');
        Access::object($pmReport);

        $pmReport->load(['machine.location', 'pmForm', 'excelTemplate', 'creator', 'examiner', 'approver', 'printer']);
        $logs = ActivityLog::with('user')
            ->where('subject_type', $pmReport->getTable())
            ->where('subject_id', $pmReport->id)
            ->orderBy('id')
            ->get();

        $matchedTemplate = $templateService->resolveTemplateForReport($pmReport);
        $pdfEngineReady = $documentGenerator->isPdfEngineAvailable();
        $fields = $pmReport->form_snapshot['fields'] ?? [];
        $groupedFields = \App\Services\PmFormSchema::groupBySection($fields);

        $user = auth()->user();
        $canEditDraft = $pmReport->isEditable()
            && ($user->can('pm.submit') || $user->can('pm.create'))
            && ($user->is_admin || (int) $pmReport->created_by === (int) $user->id);

        return view('pm.show', compact(
            'pmReport',
            'logs',
            'matchedTemplate',
            'pdfEngineReady',
            'fields',
            'groupedFields',
            'canEditDraft'
        ));
    }

    public function save(Request $request, PmReport $pmReport, PmApprovalService $approvalService)
    {
        Access::object($pmReport);

        $user = auth()->user();
        $action = $request->input('action', 'draft') === 'submit' ? 'submit' : 'draft';
        Access::require($action === 'submit' ? 'pm.submit' : 'pm.create');

        if (! $user->is_admin && (int) $pmReport->created_by !== (int) $user->id) {
            abort(403, 'Hanya teknisi pembuat draft atau administrator yang dapat mengubah draft ini.');
        }

        $maxKb = (int) config('pm.max_photo_kb', 5120);
        $request->validate([
            'answers' => 'nullable|array',
            'notes' => 'nullable|string|max:2000',
            'photos' => 'nullable|array',
            'photos.*' => "nullable|file|image|mimes:jpg,jpeg,png,webp|max:{$maxKb}",
        ]);

        $uploadedPhotos = $request->file('photos', []);
        if (! is_array($uploadedPhotos)) {
            $uploadedPhotos = [];
        }

        $updated = $approvalService->saveAnswers(
            $pmReport,
            (array) $request->input('answers', []),
            $uploadedPhotos,
            $request->input('notes'),
            $action,
            $user
        );

        $message = $action === 'submit'
            ? "Laporan {$updated->report_code} berhasil dikirim ke antrean Pemeriksaan (Tahap 1)."
            : "Draft laporan {$updated->report_code} berhasil disimpan.";

        return redirect()->route('pm.show', $updated)->with('success', $message);
    }

    public function examine(Request $request, PmReport $pmReport, PmApprovalService $approvalService)
    {
        Access::require('pm.examine');
        Access::object($pmReport);

        $data = $request->validate([
            'decision' => 'required|in:pass,reject',
            'note' => 'nullable|string|max:2000',
            'signature' => 'nullable|string',
        ]);

        $updated = $approvalService->examine(
            $pmReport,
            auth()->user(),
            $data['decision'],
            $data['note'] ?? null,
            $data['signature'] ?? null
        );

        $msg = $updated->status === PmReport::STATUS_WAITING_APPROVAL
            ? "Pemeriksaan Tahap 1 lolos. Laporan {$updated->report_code} diteruskan ke Persetujuan (Tahap 2)."
            : "Laporan {$updated->report_code} ditolak pada Pemeriksaan. Proses dihentikan.";

        return redirect()->route('pm.show', $updated)->with('success', $msg);
    }

    public function approve(Request $request, PmReport $pmReport, PmApprovalService $approvalService)
    {
        Access::require('pm.approve');
        Access::object($pmReport);

        $data = $request->validate([
            'decision' => 'required|in:approve,reject',
            'note' => 'nullable|string|max:2000',
            'signature' => 'nullable|string',
        ]);

        $updated = $approvalService->approve(
            $pmReport,
            auth()->user(),
            $data['decision'],
            $data['note'] ?? null,
            $data['signature'] ?? null
        );

        if ($updated->status === PmReport::STATUS_APPROVED) {
            $docInfo = match ($updated->output_status) {
                PmReport::OUTPUT_READY_PDF => 'Dokumen PDF & Excel final berhasil dibuat dan dikunci.',
                PmReport::OUTPUT_READY_XLSX => 'Dokumen Excel (.xlsx) final berhasil dibuat dan dikunci (LibreOffice belum aktif di server).',
                default => 'Laporan disetujui, namun dokumen cetak belum tersedia: '.($updated->output_error ?: 'Template Excel belum diunggah.'),
            };

            return redirect()->route('pm.show', $updated)->with('success', "Laporan {$updated->report_code} disetujui. {$docInfo}");
        }

        return redirect()->route('pm.show', $updated)->with('success', "Laporan {$updated->report_code} ditolak pada Persetujuan. Proses dihentikan.");
    }

    public function regenerate(PmReport $pmReport, PmDocumentGeneratorService $documentGenerator)
    {
        Access::object($pmReport);
        if (! auth()->user()->can('pm.approve') && ! auth()->user()->can('pm.export') && ! auth()->user()->can('pm.templates.manage')) {
            abort(403);
        }
        abort_unless($pmReport->isFinal(), 422, 'Hanya laporan yang sudah Disetujui yang dapat digenerate ulang dokumen finalnya.');

        $updated = $documentGenerator->finalize($pmReport);
        ActivityLog::record($updated, 'pm_document_regenerated', ['output_status' => $updated->output_status]);

        $msg = match ($updated->output_status) {
            PmReport::OUTPUT_READY_PDF => 'Dokumen PDF & Excel final berhasil digenerate ulang.',
            PmReport::OUTPUT_READY_XLSX => 'Dokumen Excel (.xlsx) final berhasil digenerate ulang.',
            default => 'Gagal generate dokumen: '.($updated->output_error ?: 'Template Excel belum tersedia.'),
        };

        return redirect()->route('pm.show', $updated)->with($updated->hasPrintableDocument() ? 'success' : 'error', $msg);
    }

    public function preview(PmReport $pmReport, PmDocumentGeneratorService $documentGenerator)
    {
        Access::object($pmReport);
        if (! auth()->user()->can('pm.preview') && ! auth()->user()->can('pm.view')) {
            abort(403);
        }

        // Jika sudah final dan PDF tersedia, tampilkan PDF final secara inline
        if ($pmReport->isFinal() && $pmReport->final_pdf_path && Storage::disk('local')->exists($pmReport->final_pdf_path)) {
            $abs = Storage::disk('local')->path($pmReport->final_pdf_path);

            return response()->file($abs, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$documentGenerator->safeFilename($pmReport->report_code).'.pdf"',
            ]);
        }

        try {
            $draft = $documentGenerator->generateDraft($pmReport);
        } catch (RuntimeException $e) {
            return redirect()->route('pm.show', $pmReport)->withErrors(['preview' => $e->getMessage()]);
        }

        if ($draft['format'] === 'pdf') {
            return response()->file($draft['path'], [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$draft['filename'].'"',
            ]);
        }

        return response()->download($draft['path'], $draft['filename'])->deleteFileAfterSend(true);
    }

    public function download(PmReport $pmReport, string $format, PmApprovalService $approvalService, PmDocumentGeneratorService $documentGenerator)
    {
        Access::require('pm.export');
        Access::object($pmReport);
        abort_unless($pmReport->isFinal(), 422, 'Dokumen final hanya tersedia untuk laporan berstatus Disetujui.');

        $path = $format === 'pdf' ? $pmReport->final_pdf_path : $pmReport->final_xlsx_path;
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return redirect()->route('pm.show', $pmReport)->withErrors([
                'download' => 'File '.strtoupper($format).' final belum tersedia. Pastikan template Excel sudah diunggah lalu klik Generate Ulang.',
            ]);
        }

        $approvalService->markPrinted($pmReport, auth()->user(), $format);
        $machineSnap = $pmReport->machine_snapshot ?? [];
        $downloadName = $documentGenerator->safeFilename(implode(' - ', array_filter([
            $pmReport->report_code,
            $machineSnap['name'] ?? $pmReport->machine?->name,
            $machineSnap['code'] ?? $pmReport->machine?->code,
            $pmReport->periodLabel(),
        ]))).'.'.$format;

        return response()->download(Storage::disk('local')->path($path), $downloadName);
    }

    public function batchZip(Request $request, PmDocumentGeneratorService $documentGenerator)
    {
        Access::require('pm.export');

        $maxBatch = (int) config('pm.max_batch_zip', 100);
        $data = $request->validate([
            'report_ids' => "required|array|min:1|max:{$maxBatch}",
            'report_ids.*' => ['required', 'integer', 'exists:'.(new PmReport)->getTable().',id'],
        ]);

        $ids = array_values(array_unique(array_map('intval', $data['report_ids'])));
        $reports = Access::scope(PmReport::query())
            ->with('machine:id,code,name')
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get();

        if ($reports->count() !== count($ids)) {
            abort(403, 'Sebagian laporan berada di luar lingkup cabang Anda.');
        }

        try {
            $zip = $documentGenerator->buildBatchZip($reports, auth()->user());
        } catch (RuntimeException $e) {
            return redirect()->route('pm.index')->withErrors(['batch' => $e->getMessage()]);
        }

        return response()->download($zip['path'], $zip['filename'])->deleteFileAfterSend(true);
    }

    public function photo(PmReport $pmReport, string $fieldKey)
    {
        Access::require('pm.view');
        Access::object($pmReport);

        $photos = is_array($pmReport->photos) ? $pmReport->photos : [];
        $path = $photos[$fieldKey] ?? null;
        if (! $path || ! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return response()->file(Storage::disk('local')->path($path));
    }

    public function signature(PmReport $pmReport, string $slot)
    {
        Access::require('pm.view');
        Access::object($pmReport);

        $path = $pmReport->signaturePath($slot);
        if (! $path || ! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }
}
