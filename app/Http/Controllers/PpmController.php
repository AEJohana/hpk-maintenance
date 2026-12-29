<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Component;
use App\Models\Department;
use App\Models\Location;
use App\Models\Machine;
use App\Models\RepairRequest;
use App\Models\User;
use App\Services\Access;
use App\Services\PpmNotificationService;
use App\Services\PpmNumberGenerator;
use App\Services\SignatureStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PpmController extends Controller
{
    public function notificationStatus(PpmNotificationService $service)
    {
        return response()
            ->json($service->statusFor(auth()->user()))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    public function index(Request $request)
    {
        Access::require('ppm.view');

        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(RepairRequest::statusLabels()))],
            'urgency' => ['nullable', Rule::in(array_keys(RepairRequest::urgencyLabels()))],
            'location_id' => ['nullable', 'integer', 'exists:'.(new Location)->getTable().',id'],
            'q' => 'nullable|string|max:120',
        ]);

        $user = auth()->user();
        $baseQuery = RepairRequest::visibleQueryFor($user);

        $statRow = (clone $baseQuery)->selectRaw(
            'COUNT(*) as total, '
            .'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as waiting_function_head, '
            .'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as waiting_maintenance, '
            .'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as in_progress, '
            .'SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) as waiting_closing, '
            .'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed, '
            .'SUM(CASE WHEN urgency = ? AND status NOT IN (?, ?) THEN 1 ELSE 0 END) as urgent_open',
            [
                RepairRequest::STATUS_WAITING_FUNCTION_HEAD,
                RepairRequest::STATUS_WAITING_MAINTENANCE,
                RepairRequest::STATUS_IN_PROGRESS,
                RepairRequest::STATUS_WAITING_MAINTENANCE_HEAD,
                RepairRequest::STATUS_WAITING_HANDOVER,
                RepairRequest::STATUS_COMPLETED,
                RepairRequest::URGENCY_MENDESAK,
                RepairRequest::STATUS_COMPLETED,
                RepairRequest::STATUS_REJECTED,
            ]
        )->first();

        $stats = [
            'total' => (int) ($statRow->total ?? 0),
            'waiting_function_head' => (int) ($statRow->waiting_function_head ?? 0),
            'waiting_maintenance' => (int) ($statRow->waiting_maintenance ?? 0),
            'in_progress' => (int) ($statRow->in_progress ?? 0),
            'waiting_closing' => (int) ($statRow->waiting_closing ?? 0),
            'completed' => (int) ($statRow->completed ?? 0),
            'urgent_open' => (int) ($statRow->urgent_open ?? 0),
        ];

        $query = (clone $baseQuery)->with(['location', 'machine', 'requester']);

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['urgency'])) {
            $query->where('urgency', $filters['urgency']);
        }
        if (! empty($filters['location_id'])) {
            $query->where('location_id', (int) $filters['location_id']);
        }
        if (! empty($filters['q'])) {
            $term = trim($filters['q']);
            $query->where(function ($q) use ($term) {
                $q->where('pp_number', 'like', "%{$term}%")
                    ->orWhere('machine_name', 'like', "%{$term}%")
                    ->orWhere('machine_code', 'like', "%{$term}%")
                    ->orWhere('section_name', 'like', "%{$term}%")
                    ->orWhere('sub_section_name', 'like', "%{$term}%")
                    ->orWhere('damage_description', 'like', "%{$term}%");
            });
        }

        $repairRequests = $query->orderByDesc('id')->paginate(20)->withQueryString();
        $canViewMaintenanceSection = RepairRequest::canViewMaintenanceSection($user);
        $userLocIds = $user->assignedLocationIds();
        $locations = Access::scope(Location::query())
            ->where('active', true)
            ->when(! $canViewMaintenanceSection && $userLocIds !== [], fn ($lq) => $lq->whereIn('id', $userLocIds))
            ->orderBy('area')
            ->orderBy('name')
            ->get();

        return view('ppm.index', compact(
            'repairRequests',
            'stats',
            'filters',
            'locations',
            'canViewMaintenanceSection'
        ));
    }

    public function create(Request $request)
    {
        Access::require('ppm.create');

        $user = auth()->user();
        $user->loadMissing('locations');
        $locations = Access::scope(Location::query())->select(['id', 'name', 'area'])->where('active', true)->orderBy('area')->orderBy('name')->get();
        $machines = Access::scope(Machine::query())
            ->select(['id', 'code', 'name', 'location_id'])
            ->with(['location:id,name,area'])
            ->where('active', true)
            ->orderBy('code')
            ->get();

        $prefillMachine = null;
        if ($request->filled('machine_id')) {
            $candidate = Machine::with(['location'])->find($request->integer('machine_id'));
            if ($candidate && $candidate->active) {
                Access::object($candidate);
                $prefillMachine = $candidate;
            }
        }

        return view('ppm.create', compact('locations', 'machines', 'prefillMachine', 'user'));
    }

    public function store(Request $request, SignatureStorage $signatures)
    {
        Access::require('ppm.create');

        $data = $request->validate([
            'machine_id' => ['nullable', 'integer', 'exists:'.(new Machine)->getTable().',id'],
            'machine_name' => 'required|string|max:150',
            'machine_code' => 'required|string|max:100',
            'location_id' => ['nullable', 'integer', 'exists:'.(new Location)->getTable().',id'],
            'section_name' => 'nullable|string|max:150',
            'sub_section_name' => 'nullable|string|max:150',
            'broken_date' => 'required|date_format:Y-m-d',
            'broken_time' => 'required|date_format:H:i',
            'urgency' => ['required', Rule::in([RepairRequest::URGENCY_MENDESAK, RepairRequest::URGENCY_NORMAL])],
            'damage_description' => 'required|string|max:4000',
            'signature' => 'required|string',
        ]);

        $machine = ! empty($data['machine_id']) ? Machine::with('location')->findOrFail($data['machine_id']) : null;
        $location = ! empty($data['location_id']) ? Location::findOrFail($data['location_id']) : ($machine?->location);

        if ($machine) {
            Access::object($machine);
        }
        if ($location) {
            Access::object($location);
        }

        $sectionName = trim((string) ($data['section_name'] ?? ''));
        if ($sectionName === '') {
            $sectionName = $location?->area ?: ($location?->name ?: '');
        }
        if ($sectionName === '') {
            throw ValidationException::withMessages(['section_name' => 'Area / Seksi wajib diisi atau pilih lokasi.']);
        }
        $subSectionName = trim((string) ($data['sub_section_name'] ?? ''));
        if ($subSectionName === '' && $location) {
            $subSectionName = $location->name;
        }

        $user = auth()->user();
        $branchId = $machine?->branch_id
            ?? $location?->branch_id
            ?? $user->branch_id
            ?? Branch::query()->value('id');

        $brokenAt = Carbon::createFromFormat('Y-m-d H:i', $data['broken_date'].' '.$data['broken_time']);

        $ppm = DB::transaction(function () use ($data, $branchId, $brokenAt, $user, $signatures, $location, $sectionName, $subSectionName) {
            $ppm = RepairRequest::create([
                'branch_id' => $branchId,
                'status' => RepairRequest::STATUS_WAITING_FUNCTION_HEAD,
                'department_id' => null,
                'section_name' => $sectionName,
                'location_id' => $location?->id ?? ($data['location_id'] ?? null),
                'sub_section_name' => $subSectionName !== '' ? $subSectionName : null,
                'machine_id' => $data['machine_id'] ?? null,
                'machine_name' => trim($data['machine_name']),
                'machine_code' => trim($data['machine_code']),
                'broken_at' => $brokenAt,
                'urgency' => $data['urgency'],
                'damage_description' => trim($data['damage_description']),
                'requested_by' => $user->id,
                'requested_by_name' => $user->name,
                'requested_by_position' => $user->position,
                'requested_at' => now(),
            ]);

            $path = $signatures->store($ppm, 'requested', $data['signature'], 'signature');
            $ppm->update(['requested_signature_path' => $path]);

            ActivityLog::record($ppm, 'ppm_created', [
                'machine_code' => $ppm->machine_code,
                'machine_name' => $ppm->machine_name,
                'urgency' => $ppm->urgency,
            ]);

            return $ppm;
        });

        return redirect()->route('ppm.show', $ppm)
            ->with('success', 'Permohonan Perbaikan Mesin / Alat (PPM) berhasil diajukan dan menunggu persetujuan Kepala Fungsi.');
    }

    public function show(RepairRequest $repairRequest)
    {
        $this->authorizeView($repairRequest);

        $user = auth()->user();
        $canViewMaintenanceSection = RepairRequest::canViewMaintenanceSection($user);

        $repairRequest->load([
            'department',
            'location',
            'machine.components',
            'technicians',
            'parts',
            'requester',
            'knower',
            'receiver',
            'reporter',
            'approver',
            'handoverUser',
        ]);

        $logsQuery = ActivityLog::with('user')
            ->where('subject_type', $repairRequest->getTable())
            ->where('subject_id', $repairRequest->id)
            ->orderBy('id');

        if (! $canViewMaintenanceSection) {
            $logsQuery->whereNotIn('action', ['ppm_work_updated']);
        }

        $logs = $logsQuery->get();

        $technicianSuggestions = $canViewMaintenanceSection
            ? Access::scope(User::query())->where('active', true)->orderBy('name')->get(['id', 'name', 'position'])
            : collect();

        $componentSuggestions = ($canViewMaintenanceSection && $repairRequest->machine_id)
            ? Component::where('machine_id', $repairRequest->machine_id)->where('active', true)->orderBy('name')->get()
            : collect();

        return view('ppm.show', [
            'ppm' => $repairRequest,
            'logs' => $logs,
            'canViewMaintenanceSection' => $canViewMaintenanceSection,
            'technicianSuggestions' => $technicianSuggestions,
            'componentSuggestions' => $componentSuggestions,
            'user' => $user,
        ]);
    }

    public function know(Request $request, RepairRequest $repairRequest, SignatureStorage $signatures)
    {
        Access::require('ppm.know');
        Access::object($repairRequest);

        $data = $request->validate([
            'decision' => 'required|in:approved,rejected',
            'rejection_reason' => 'required_if:decision,rejected|nullable|string|max:2000',
            'signature' => 'required_if:decision,approved|nullable|string',
        ], [
            'rejection_reason.required_if' => 'Alasan penolakan wajib diisi jika permohonan ditolak.',
            'signature.required_if' => 'Tanda tangan Kepala Fungsi wajib diisi untuk menyetujui.',
        ]);

        $user = auth()->user();

        DB::transaction(function () use ($repairRequest, $data, $user, $signatures) {
            $ppm = RepairRequest::whereKey($repairRequest->id)->lockForUpdate()->firstOrFail();
            abort_unless($ppm->status === RepairRequest::STATUS_WAITING_FUNCTION_HEAD, 409, 'Status PPM sudah berubah.');
            abort_unless($ppm->canUserKnow($user), 403, 'Anda tidak berwenang menandatangani PPM dari area/lokasi ini.');

            if ($data['decision'] === 'approved') {
                $path = $signatures->store($ppm, 'known', $data['signature'], 'signature');
                $ppm->update([
                    'status' => RepairRequest::STATUS_WAITING_MAINTENANCE,
                    'known_by' => $user->id,
                    'known_by_name' => $user->name,
                    'known_by_position' => $user->position,
                    'known_at' => now(),
                    'known_signature_path' => $path,
                ]);
                ActivityLog::record($ppm, 'ppm_known', ['known_by' => $user->name]);
            } else {
                $ppm->update([
                    'status' => RepairRequest::STATUS_REJECTED,
                    'known_by' => $user->id,
                    'known_by_name' => $user->name,
                    'known_by_position' => $user->position,
                    'known_at' => now(),
                    'rejection_reason' => trim((string) $data['rejection_reason']),
                ]);
                ActivityLog::record($ppm, 'ppm_rejected', ['reason' => $ppm->rejection_reason]);
            }
        });

        $message = $data['decision'] === 'approved'
            ? 'PPM telah diketahui Kepala Fungsi dan diteruskan ke Maintenance.'
            : 'PPM telah ditolak oleh Kepala Fungsi.';

        return redirect()->route('ppm.show', $repairRequest)->with('success', $message);
    }

    public function receive(Request $request, RepairRequest $repairRequest, PpmNumberGenerator $generator, SignatureStorage $signatures)
    {
        Access::require('ppm.receive');
        Access::object($repairRequest);

        $data = $request->validate([
            'received_date' => 'required|date_format:Y-m-d',
            'received_time' => 'required|date_format:H:i',
            'signature' => 'required|string',
            'technicians' => 'nullable|array|max:20',
            'technicians.*.user_id' => ['nullable', 'integer', 'exists:'.(new User)->getTable().',id'],
            'technicians.*.technician_name' => 'nullable|string|max:120',
            'technicians.*.role_note' => 'nullable|string|max:100',
        ]);

        $user = auth()->user();
        $receivedAt = Carbon::createFromFormat('Y-m-d H:i', $data['received_date'].' '.$data['received_time']);

        $ppNumber = DB::transaction(function () use ($repairRequest, $data, $user, $receivedAt, $generator, $signatures) {
            $ppm = RepairRequest::whereKey($repairRequest->id)->lockForUpdate()->firstOrFail();
            abort_unless($ppm->status === RepairRequest::STATUS_WAITING_MAINTENANCE, 409, 'Status PPM tidak menunggu penerimaan Maintenance.');

            $generated = $generator->generate($receivedAt);
            $path = $signatures->store($ppm, 'received', $data['signature'], 'signature');

            $ppm->update([
                'pp_number' => $generated['pp_number'],
                'pp_sequence' => $generated['pp_sequence'],
                'pp_year' => $generated['pp_year'],
                'pp_month' => $generated['pp_month'],
                'status' => RepairRequest::STATUS_IN_PROGRESS,
                'received_at' => $receivedAt,
                'received_by' => $user->id,
                'received_by_name' => $user->name,
                'received_by_position' => $user->position,
                'received_signed_at' => now(),
                'received_signature_path' => $path,
            ]);

            if (! empty($data['technicians'])) {
                $this->syncTechnicians($ppm, $data['technicians']);
            }

            ActivityLog::record($ppm, 'ppm_received', [
                'pp_number' => $generated['pp_number'],
                'received_at' => $receivedAt->toDateTimeString(),
            ]);

            return $generated['pp_number'];
        });

        return redirect()->route('ppm.show', $repairRequest)
            ->with('success', "PPM diterima Maintenance dengan NO. P/P: {$ppNumber}.");
    }

    public function updateWork(Request $request, RepairRequest $repairRequest)
    {
        Access::require('ppm.work');
        Access::object($repairRequest);

        $data = $this->validateWorkData($request);

        DB::transaction(function () use ($repairRequest, $data) {
            $ppm = RepairRequest::whereKey($repairRequest->id)->lockForUpdate()->firstOrFail();
            abort_unless($ppm->status === RepairRequest::STATUS_IN_PROGRESS, 409, 'Detail perbaikan hanya dapat diubah saat status Dalam Perbaikan.');

            $ppm->update([
                'repair_action' => isset($data['repair_action']) && trim($data['repair_action']) !== '' ? trim($data['repair_action']) : null,
            ]);

            $techCount = $this->syncTechnicians($ppm, $data['technicians'] ?? []);
            $partsCount = $this->syncParts($ppm, $data['parts'] ?? []);

            ActivityLog::record($ppm, 'ppm_work_updated', [
                'technicians_count' => $techCount,
                'parts_count' => $partsCount,
            ]);
        });

        return redirect()->route('ppm.show', $repairRequest)
            ->with('success', 'Progres perbaikan (petugas, tindakan perbaikan, dan spare part) berhasil disimpan.');
    }

    public function report(Request $request, RepairRequest $repairRequest, SignatureStorage $signatures)
    {
        Access::require('ppm.report');
        Access::object($repairRequest);

        $data = $request->validate([
            'finished_date' => 'required|date_format:Y-m-d',
            'finished_time' => 'required|date_format:H:i',
            'add_to_checklist' => 'required|in:0,1',
            'add_to_checklist_note' => 'nullable|string|max:2000',
            'provide_sparepart' => 'required|in:0,1',
            'provide_sparepart_note' => 'nullable|string|max:2000',
            'signature' => 'required|string',
            'repair_action' => 'nullable|string|max:5000',
            'technicians' => 'nullable|array|max:20',
            'technicians.*.user_id' => ['nullable', 'integer', 'exists:'.(new User)->getTable().',id'],
            'technicians.*.technician_name' => 'nullable|string|max:120',
            'technicians.*.role_note' => 'nullable|string|max:100',
            'parts' => 'nullable|array|max:50',
            'parts.*.component_id' => ['nullable', 'integer', 'exists:'.(new Component)->getTable().',id'],
            'parts.*.part_name' => 'nullable|string|max:150',
            'parts.*.specification' => 'nullable|string|max:150',
            'parts.*.quantity' => 'nullable|numeric|min:0.01|max:999999',
            'parts.*.unit' => 'nullable|string|max:40',
            'parts.*.notes' => 'nullable|string|max:255',
        ]);

        $user = auth()->user();
        $finishedAt = Carbon::createFromFormat('Y-m-d H:i', $data['finished_date'].' '.$data['finished_time']);

        DB::transaction(function () use ($repairRequest, $request, $data, $user, $finishedAt, $signatures) {
            $ppm = RepairRequest::whereKey($repairRequest->id)->lockForUpdate()->firstOrFail();
            abort_unless($ppm->status === RepairRequest::STATUS_IN_PROGRESS, 409, 'Laporan selesai hanya dapat dikirim saat status Dalam Perbaikan.');

            if ($request->has('repair_action')) {
                $ppm->repair_action = trim((string) $data['repair_action']) !== '' ? trim((string) $data['repair_action']) : null;
            }
            if ($request->has('technicians')) {
                $this->syncTechnicians($ppm, $data['technicians'] ?? []);
            }
            if ($request->has('parts')) {
                $this->syncParts($ppm, $data['parts'] ?? []);
            }

            if ($ppm->technicians()->count() < 1) {
                throw ValidationException::withMessages([
                    'technicians' => 'Minimal 1 petugas perbaikan wajib diisi pada Section 2 sebelum melaporkan selesai.',
                ]);
            }

            if (empty(trim((string) $ppm->repair_action))) {
                throw ValidationException::withMessages([
                    'repair_action' => 'Tindakan perbaikan pada Section 2 wajib diisi sebelum melaporkan selesai.',
                ]);
            }

            $path = $signatures->store($ppm, 'reported', $data['signature'], 'signature');

            $ppm->fill([
                'status' => RepairRequest::STATUS_WAITING_MAINTENANCE_HEAD,
                'finished_at' => $finishedAt,
                'reported_by' => $user->id,
                'reported_by_name' => $user->name,
                'reported_by_position' => $user->position,
                'reported_at' => now(),
                'reported_signature_path' => $path,
                'add_to_checklist' => (bool) ((int) $data['add_to_checklist']),
                'add_to_checklist_note' => isset($data['add_to_checklist_note']) && trim($data['add_to_checklist_note']) !== '' ? trim($data['add_to_checklist_note']) : null,
                'provide_sparepart' => (bool) ((int) $data['provide_sparepart']),
                'provide_sparepart_note' => isset($data['provide_sparepart_note']) && trim($data['provide_sparepart_note']) !== '' ? trim($data['provide_sparepart_note']) : null,
            ]);
            $ppm->save();

            ActivityLog::record($ppm, 'ppm_reported', [
                'finished_at' => $finishedAt->toDateTimeString(),
                'add_to_checklist' => $ppm->add_to_checklist,
                'provide_sparepart' => $ppm->provide_sparepart,
            ]);
        });

        return redirect()->route('ppm.show', $repairRequest)
            ->with('success', 'Laporan penyelesaian perbaikan telah dikirim dan menunggu persetujuan Kepala Maintenance.');
    }

    public function approve(Request $request, RepairRequest $repairRequest, SignatureStorage $signatures)
    {
        Access::require('ppm.approve');
        Access::object($repairRequest);

        $data = $request->validate([
            'signature' => 'required|string',
        ]);

        $user = auth()->user();

        DB::transaction(function () use ($repairRequest, $data, $user, $signatures) {
            $ppm = RepairRequest::whereKey($repairRequest->id)->lockForUpdate()->firstOrFail();
            abort_unless($ppm->status === RepairRequest::STATUS_WAITING_MAINTENANCE_HEAD, 409, 'Status PPM tidak menunggu persetujuan Kepala Maintenance.');

            $path = $signatures->store($ppm, 'approved', $data['signature'], 'signature');

            $ppm->update([
                'status' => RepairRequest::STATUS_WAITING_HANDOVER,
                'approved_by' => $user->id,
                'approved_by_name' => $user->name,
                'approved_by_position' => $user->position,
                'approved_at' => now(),
                'approved_signature_path' => $path,
            ]);

            ActivityLog::record($ppm, 'ppm_approved', ['approved_by' => $user->name]);
        });

        return redirect()->route('ppm.show', $repairRequest)
            ->with('success', 'Penyelesaian perbaikan disetujui Kepala Maintenance dan siap diserahterimakan ke Pemohon.');
    }

    public function handover(Request $request, RepairRequest $repairRequest, SignatureStorage $signatures)
    {
        Access::require('ppm.handover');
        Access::object($repairRequest);

        $data = $request->validate([
            'handover_date' => 'required|date_format:Y-m-d',
            'handover_time' => 'required|date_format:H:i',
            'handover_notes' => 'nullable|string|max:2000',
            'signature' => 'required|string',
        ]);

        $user = auth()->user();
        $handoverAt = Carbon::createFromFormat('Y-m-d H:i', $data['handover_date'].' '.$data['handover_time']);

        DB::transaction(function () use ($repairRequest, $data, $user, $handoverAt, $signatures) {
            $ppm = RepairRequest::whereKey($repairRequest->id)->lockForUpdate()->firstOrFail();
            abort_unless($ppm->status === RepairRequest::STATUS_WAITING_HANDOVER, 409, 'Status PPM tidak menunggu serah terima Pemohon.');
            abort_unless($ppm->canUserHandover($user), 403, 'Anda tidak berwenang menandatangani serah terima untuk PPM ini.');

            $path = $signatures->store($ppm, 'handover', $data['signature'], 'signature');

            $ppm->update([
                'status' => RepairRequest::STATUS_COMPLETED,
                'handover_received_at' => $handoverAt,
                'handover_by' => $user->id,
                'handover_by_name' => $user->name,
                'handover_by_position' => $user->position,
                'handover_signed_at' => now(),
                'handover_signature_path' => $path,
                'handover_notes' => isset($data['handover_notes']) && trim($data['handover_notes']) !== '' ? trim($data['handover_notes']) : null,
            ]);

            ActivityLog::record($ppm, 'ppm_completed', [
                'handover_received_at' => $handoverAt->toDateTimeString(),
                'handover_by' => $user->name,
            ]);
        });

        return redirect()->route('ppm.show', $repairRequest)
            ->with('success', 'Serah terima perbaikan telah dikonfirmasi dan PPM dinyatakan selesai.');
    }

    public function print(RepairRequest $repairRequest)
    {
        $this->authorizeView($repairRequest);

        $repairRequest->load(['department', 'location', 'machine', 'technicians', 'parts']);
        $canViewMaintenanceSection = RepairRequest::canViewMaintenanceSection(auth()->user());

        return view('ppm.print', [
            'ppm' => $repairRequest,
            'canViewMaintenanceSection' => $canViewMaintenanceSection,
        ]);
    }

    public function printCompact(RepairRequest $repairRequest)
    {
        $this->authorizeView($repairRequest);

        $repairRequest->load(['department', 'location', 'machine', 'technicians', 'parts']);
        $canViewMaintenanceSection = RepairRequest::canViewMaintenanceSection(auth()->user());
        $fullPrintUrl = route('ppm.print', $repairRequest);
        $qrSvg = $repairRequest->getPrintQrSvg(116);

        return view('ppm.print-compact', [
            'ppm' => $repairRequest,
            'canViewMaintenanceSection' => $canViewMaintenanceSection,
            'fullPrintUrl' => $fullPrintUrl,
            'qrSvg' => $qrSvg,
        ]);
    }

    public function signature(RepairRequest $repairRequest, string $slot)
    {
        $this->authorizeView($repairRequest);

        abort_unless(array_key_exists($slot, RepairRequest::SIGNATURE_SLOTS), 404);

        if ($slot === 'received' && ! RepairRequest::canViewMaintenanceSection(auth()->user())) {
            abort(403);
        }

        $path = $repairRequest->signaturePath($slot);
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function lookupMachine(Request $request)
    {
        Access::require('ppm.create');

        $data = $request->validate([
            'code' => 'required|string|max:255',
        ]);

        $code = trim($data['code']);
        $machine = Access::scope(Machine::query())
            ->with(['location'])
            ->where('active', true)
            ->where('qr_value', $code)
            ->first();

        if (! $machine && str_contains($code, ' / ')) {
            $segments = array_map('trim', explode(' / ', $code));
            if (isset($segments[1]) && $segments[1] !== '') {
                $machine = Access::scope(Machine::query())
                    ->with(['location'])
                    ->where('active', true)
                    ->where('code', $segments[1])
                    ->first();
            }
        }

        if (! $machine) {
            $machine = Access::scope(Machine::query())
                ->with(['location'])
                ->where('active', true)
                ->where('code', $code)
                ->first();
        }

        if (! $machine) {
            return response()->json(['message' => 'Mesin tidak ditemukan pada QR code ini.'], 404);
        }

        return response()->json([
            'id' => $machine->id,
            'name' => $machine->name,
            'code' => $machine->code,
            'location_id' => $machine->location_id,
            'location_area' => $machine->location?->area ?? '',
            'location_name' => $machine->location?->name ?? '',
        ]);
    }

    private function authorizeView(RepairRequest $repairRequest): void
    {
        Access::require('ppm.view');
        Access::object($repairRequest);
        abort_unless($repairRequest->canUserView(auth()->user()), 403);
    }

    private function validateWorkData(Request $request): array
    {
        return $request->validate([
            'repair_action' => 'nullable|string|max:5000',
            'technicians' => 'nullable|array|max:20',
            'technicians.*.user_id' => ['nullable', 'integer', 'exists:'.(new User)->getTable().',id'],
            'technicians.*.technician_name' => 'nullable|string|max:120',
            'technicians.*.role_note' => 'nullable|string|max:100',
            'parts' => 'nullable|array|max:50',
            'parts.*.component_id' => ['nullable', 'integer', 'exists:'.(new Component)->getTable().',id'],
            'parts.*.part_name' => 'nullable|string|max:150',
            'parts.*.specification' => 'nullable|string|max:150',
            'parts.*.quantity' => 'nullable|numeric|min:0.01|max:999999',
            'parts.*.unit' => 'nullable|string|max:40',
            'parts.*.notes' => 'nullable|string|max:255',
        ]);
    }

    private function syncTechnicians(RepairRequest $ppm, array $rows): int
    {
        $ppm->technicians()->delete();
        $count = 0;

        foreach (array_values($rows) as $index => $row) {
            $name = trim((string) ($row['technician_name'] ?? ''));
            $userId = ! empty($row['user_id']) ? (int) $row['user_id'] : null;

            if ($name === '' && $userId) {
                $matchedUser = User::find($userId);
                $name = $matchedUser?->name ?? '';
            }

            if ($name === '') {
                continue;
            }

            if (! $userId) {
                $matched = Access::scope(User::query())->where('name', $name)->first();
                $userId = $matched?->id;
            }

            $ppm->technicians()->create([
                'user_id' => $userId,
                'technician_name' => $name,
                'role_note' => isset($row['role_note']) && trim((string) $row['role_note']) !== '' ? trim((string) $row['role_note']) : null,
                'sort_order' => $index,
            ]);
            $count++;
        }

        return $count;
    }

    private function syncParts(RepairRequest $ppm, array $rows): int
    {
        $ppm->parts()->delete();
        $count = 0;

        foreach (array_values($rows) as $index => $row) {
            $name = trim((string) ($row['part_name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $componentId = ! empty($row['component_id']) ? (int) $row['component_id'] : null;
            if (! $componentId && $ppm->machine_id) {
                $matchedComp = Component::where('machine_id', $ppm->machine_id)->where('name', $name)->first();
                $componentId = $matchedComp?->id;
            }

            $qty = isset($row['quantity']) && is_numeric($row['quantity']) && (float) $row['quantity'] > 0
                ? (float) $row['quantity']
                : 1;

            $unit = isset($row['unit']) && trim((string) $row['unit']) !== '' ? trim((string) $row['unit']) : 'pcs';

            $ppm->parts()->create([
                'component_id' => $componentId,
                'part_name' => $name,
                'specification' => isset($row['specification']) && trim((string) $row['specification']) !== '' ? trim((string) $row['specification']) : null,
                'quantity' => $qty,
                'unit' => $unit,
                'notes' => isset($row['notes']) && trim((string) $row['notes']) !== '' ? trim((string) $row['notes']) : null,
                'sort_order' => $index,
            ]);
            $count++;
        }

        return $count;
    }
}
