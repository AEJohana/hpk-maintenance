<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Inspection;
use App\Models\Machine;
use App\Models\TransferRequest;
use App\Services\Access;
use App\Services\ChecklistSchema;
use App\Services\DailyCheckService;
use App\Services\InspectionPhotoService;
use App\Services\MachineStandbyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class DailyCheckController extends Controller
{
    public function scan(Request $request, DailyCheckService $service, MachineStandbyService $standbyService)
    {
        Access::require('inspections.scan');
        $data = $request->validate([
            'code' => 'required|string|max:255',
            'lookup' => 'required|in:qr',
        ], [
            'lookup.in' => 'Input kode mesin manual tidak diizinkan. Pemeriksaan wajib melalui scan QR code.',
        ]);
        $code = trim($data['code']);
        $machine = $this->resolveMachineFromQr($code);
        if (! $machine) {
            return back()->withErrors(['code' => 'QR Code mesin belum terdaftar atau tidak valid.']);
        }
        abort_unless($machine->active, 422, 'Mesin tidak aktif.');

        if ($machine->isStandbyOn(today())) {
            $activeStandby = $machine->activeStandby()->with('setter')->first();

            return redirect()->route('daily')->with('standby_machine', [
                'machine_id' => $machine->id,
                'code' => $machine->code,
                'name' => $machine->name,
                'qr_code' => $code,
                'reason' => $activeStandby?->reason ?? 'Mesin sedang dalam status Standby.',
                'started_on' => $activeStandby?->started_on?->format('d/m/Y') ?? today()->format('d/m/Y'),
                'set_by' => $activeStandby?->setter?->name ?? 'Master Data / Sistem',
                'can_resume' => $standbyService->canOperateMachineStandby(auth()->user(), $machine),
            ]);
        }

        $formHint = $this->extractFormHint($code);
        $inspection = $service->open($machine, $formHint);
        // Scanning grants read access to this machine's current inspection, including
        // a result already submitted by another department. Editing stays restricted.
        $request->session()->put('scanned_inspections.'.$inspection->id, auth()->id());

        return redirect()->route('inspections.show', $inspection);
    }

    public function resumeStandby(Request $request, DailyCheckService $service, MachineStandbyService $standbyService)
    {
        Access::require('inspections.scan');
        $data = $request->validate([
            'code' => 'required|string|max:255',
            'lookup' => 'required|in:qr',
            'resume_note' => 'nullable|string|max:1000',
        ]);

        $code = trim($data['code']);
        $machine = $this->resolveMachineFromQr($code);
        if (! $machine) {
            return redirect()->route('daily')->withErrors(['code' => 'QR Code mesin belum terdaftar atau tidak valid.']);
        }
        abort_unless($machine->active, 422, 'Mesin tidak aktif.');
        abort_unless($standbyService->canOperateMachineStandby(auth()->user(), $machine), 403, 'Anda tidak memiliki izin mengaktifkan kembali mesin ini.');

        $standbyService->resume($machine, auth()->user(), $data['resume_note'] ?: 'Diaktifkan kembali melalui Scan QR untuk pemeriksaan harian');

        $formHint = $this->extractFormHint($code);
        $inspection = $service->open($machine->fresh(), $formHint);
        $request->session()->put('scanned_inspections.'.$inspection->id, auth()->id());

        return redirect()
            ->route('inspections.show', $inspection)
            ->with('success', "Mesin {$machine->code} diaktifkan kembali ke Beroperasi. Silakan lanjutkan pemeriksaan harian.");
    }

    private function resolveMachineFromQr(string $code): ?Machine
    {
        $machine = Access::scope(Machine::query())->where('qr_value', $code)->first();
        if (! $machine && str_contains($code, ' / ')) {
            $segments = array_map('trim', explode(' / ', $code));
            if (isset($segments[1]) && $segments[1] !== '') {
                $machine = Access::scope(Machine::query())->where('code', $segments[1])->first();
            }
        }

        return $machine;
    }

    private function extractFormHint(string $code): ?string
    {
        if (str_contains($code, ' / ')) {
            $segments = array_map('trim', explode(' / ', $code));
            if (! empty($segments[2]) && $segments[2] !== '...') {
                return $segments[2];
            }
        }

        return null;
    }

    public function show(Inspection $inspection)
    {
        $this->authorizeView($inspection);
        $logs = ActivityLog::with('user')->where('subject_type', 'inspections')->where('subject_id', $inspection->id)->orderBy('id')->get();

        $pendingTransfer = TransferRequest::with(['toDepartment', 'toLocation', 'requester'])
            ->where('machine_id', $inspection->machine_id)
            ->where('status', 'pending')
            ->first();

        return view('inspections.show', compact('inspection', 'logs', 'pendingTransfer'));
    }

    private function authorizeView(Inspection $inspection): void
    {
        Access::require('inspections.view');
        Access::object($inspection);
        $u = auth()->user();
        abort_unless($u->is_admin || $u->hasModule('verification') || $u->hasModule('daily_checksheets') || ($u->hasModule('monitoring') && ! $u->hasModule('daily')) || in_array($u->department_id, [$inspection->department_id, $inspection->owner_department_id, $inspection->machine->department_id], true)
            || session('scanned_inspections.'.$inspection->id) === $u->id, 403);
    }

    public function save(Request $request, Inspection $inspection, DailyCheckService $service, InspectionPhotoService $photoService)
    {
        $request->validate(['action' => 'required|in:draft,submit']);
        Access::require($request->action === 'submit' ? 'inspections.submit' : 'inspections.draft');
        Access::object($inspection);
        $user = auth()->user();
        $needsTransfer = ($user->department_id && (int) $inspection->machine->department_id !== (int) $user->department_id)
            || ($user->location_id && (int) $inspection->machine->location_id !== (int) $user->location_id);
        if ($request->action === 'submit' && $needsTransfer) {
            Access::require('transfers.request');
        }
        DB::transaction(function () use ($request, $inspection, $service, $photoService) {
            $machine = Machine::whereKey($inspection->machine_id)->lockForUpdate()->firstOrFail();
            $inspection = Inspection::whereKey($inspection->id)->lockForUpdate()->firstOrFail();
            abort_unless($inspection->department_id === auth()->user()->department_id, 403, 'Draft dimiliki bagian lain.');
            abort_unless(in_array($inspection->status, ['draft', 'revision']), 409, 'Hasil sudah dikirim.');
            abort_unless($machine->active, 422, 'Mesin tidak aktif.');
            abort_unless($inspection->status === 'revision' || $inspection->inspection_date->isToday(), 422, 'Draft hanya dapat dikirim pada tanggal pemeriksaan.');
            $submit = $request->input('action') === 'submit';
            $flatItems = ChecklistSchema::flatten($inspection->snapshot['items'] ?? []);
            $existingPhotos = $inspection->photos ?? [];
            $rules = [];
            foreach ($flatItems as $item) {
                $i = $item['index'];
                $allowedConditionValues = ! empty($item['allow_na']) ? ['OK', 'NG', 'NA'] : ['OK', 'NG'];
                $rules["answers.$i.value"] = array_merge(
                    [$submit ? 'required' : 'nullable'],
                    $item['type'] === 'condition' ? [Rule::in($allowedConditionValues)] : ['numeric']
                );
                $rules["answers.$i.note"] = [
                    ($submit && $request->input("answers.$i.value") === 'NG') ? 'required' : 'nullable',
                    'string',
                    'max:2000',
                ];
                $photoRule = $item['photo_rule'] ?? 'optional';
                $needsPhoto = $submit && empty($existingPhotos[$i]) && (
                    $photoRule === 'required'
                    || ($photoRule === 'required_on_ng' && $request->input("answers.$i.value") === 'NG')
                );
                $rules["photos.$i"] = array_merge(
                    [$needsPhoto ? 'required' : 'nullable'],
                    ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120']
                );
            }
            $needsCompletionPhoto = $submit && empty($inspection->completion_photo_path);
            $rules['completion_photo'] = [
                $needsCompletionPhoto ? 'required' : 'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ];

            $validated = $request->validate($rules, [
                'completion_photo.required' => 'Foto bukti setelah selesai pemeriksaan wajib diunggah sebelum mengirim hasil.',
            ]);
            $photos = $existingPhotos;
            $answers = $validated['answers'] ?? [];
            $actor = auth()->user();
            foreach ($flatItems as $item) {
                $i = $item['index'];
                if (isset($answers[$i])) {
                    $answers[$i]['key'] = $item['key'];
                }
                if ($request->hasFile("photos.$i")) {
                    $photos[$i] = $photoService->storeWatermarked(
                        $request->file("photos.$i"),
                        $inspection,
                        $actor,
                        'inspection-photos'
                    );
                }
            }

            $completionPhotoPath = $inspection->completion_photo_path;
            $completionPhotoTakenAt = $inspection->completion_photo_taken_at;
            if ($request->hasFile('completion_photo')) {
                $oldProof = $completionPhotoPath;
                $completionPhotoPath = $photoService->storeWatermarked(
                    $request->file('completion_photo'),
                    $inspection,
                    $actor,
                    'inspection-completion-photos'
                );
                $completionPhotoTakenAt = now();
                if ($oldProof && $oldProof !== $completionPhotoPath) {
                    Storage::disk('local')->delete($oldProof);
                }
            }

            $inspection->update([
                'answers' => $answers,
                'photos' => $photos,
                'completion_photo_path' => $completionPhotoPath,
                'completion_photo_taken_at' => $completionPhotoTakenAt,
                'status' => $submit ? 'pending' : $inspection->status,
                'submitted_by' => $submit ? auth()->id() : $inspection->submitted_by,
                'submitted_at' => $submit ? now() : $inspection->submitted_at,
            ]);
            ActivityLog::record($inspection, $submit ? 'submitted' : 'draft_saved', [
                'answers' => $inspection->answers,
                'photos' => $photos,
                'completion_photo_path' => $completionPhotoPath,
            ]);
            if ($submit) {
                $service->requestTransfer($machine);
            }
        });

        return back()->with('success', 'Hasil pemeriksaan disimpan.');
    }

    public function transfer(Inspection $inspection, DailyCheckService $service)
    {
        Access::require('transfers.request');
        Access::object($inspection);
        $transfer = DB::transaction(function () use ($inspection, $service) {
            $machine = Machine::whereKey($inspection->machine_id)->lockForUpdate()->firstOrFail();
            abort_unless($machine->active, 422);

            return $service->requestTransfer($machine);
        });

        if (! $transfer) {
            return back()->with('success', 'Mesin ini sudah tercatat pada bagian dan line Anda.');
        }

        if (! $transfer->wasRecentlyCreated) {
            return back()->with('success', 'Permintaan perpindahan sudah diajukan dan sedang dalam proses verifikasi.');
        }

        return back()->with('success', 'Permintaan perpindahan berhasil diajukan dan sedang dalam proses verifikasi.');
    }

    public function photo(Inspection $inspection, int $index)
    {
        $this->authorizeView($inspection);
        $path = $inspection->photos[$index] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function completionPhoto(Inspection $inspection)
    {
        $this->authorizeView($inspection);
        $path = $inspection->completion_photo_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
