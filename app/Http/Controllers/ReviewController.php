<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Inspection;
use App\Models\Location;
use App\Models\Machine;
use App\Models\MachineStandby;
use App\Models\TransferRequest;
use App\Services\Access;
use App\Services\MachineStandbyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReviewController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()->can('inspections.verify') || auth()->user()->can('inspections.revise') || auth()->user()->can('transfers.decide'), 403);

        return view('reviews', [
            'inspections' => Access::scope(Inspection::query())->with('machine.location', 'location', 'ownerLocation', 'creator')->where('status', 'pending')->when(! auth()->user()->can('inspections.view'), fn ($q) => $q->whereRaw('1=0'))->orderBy('submitted_at')->get(),
            'transfers' => Access::scope(TransferRequest::query())->with('machine', 'fromLocation', 'toLocation', 'requester')->where('status', 'pending')->when(! auth()->user()->can('transfers.decide'), fn ($q) => $q->whereRaw('1=0'))->get(),
            'standbys' => Access::scope(MachineStandby::query())->with(['machine.location', 'setter'])->where('verification_status', MachineStandby::STATUS_PENDING)->when(! auth()->user()->can('inspections.verify'), fn ($q) => $q->whereRaw('1=0'))->latest('id')->get(),
            'locations' => Access::scope(Location::query())->where('active', true)->orderBy('area')->orderBy('name')->get(),
        ]);
    }

    public function inspection(Request $request, Inspection $inspection)
    {
        $data = $request->validate(['decision' => 'required|in:verified,revision', 'reason' => 'required_if:decision,revision|nullable|string|max:2000']);
        Access::require($data['decision'] === 'verified' ? 'inspections.verify' : 'inspections.revise');
        Access::object($inspection);
        DB::transaction(function () use ($inspection, $data) {
            $inspection = Inspection::whereKey($inspection->id)->lockForUpdate()->firstOrFail();
            abort_unless($inspection->status === 'pending', 409);
            $inspection->update(['status' => $data['decision'], 'verified_by' => $data['decision'] === 'verified' ? auth()->id() : null, 'verified_at' => $data['decision'] === 'verified' ? now() : null]);
            ActivityLog::record($inspection, $data['decision'], ['reason' => $data['reason'] ?? null]);
        });

        return back()->with('success', 'Keputusan pemeriksaan disimpan.');
    }

    public function transfer(Request $request, TransferRequest $transfer)
    {
        $data = $request->validate([
            'decision' => 'required|in:approved,rejected',
            'reason' => 'required|string|max:2000',
            'to_location_id' => 'nullable|exists:'.(new Location)->getTable().',id',
        ]);
        Access::require('transfers.decide');
        Access::object($transfer);
        DB::transaction(function () use ($transfer, $data) {
            $machine = Machine::whereKey($transfer->machine_id)->lockForUpdate()->firstOrFail();
            $transfer = TransferRequest::whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            abort_unless($transfer->status === 'pending', 409);
            if ($data['decision'] === 'approved') {
                if ($transfer->from_location_id) {
                    abort_unless((int) $machine->location_id === (int) $transfer->from_location_id, 409, 'Lokasi mesin sudah berubah. Tolak permintaan lama lalu ajukan kembali.');
                }
                $targetLocationId = $data['to_location_id'] ?? $transfer->to_location_id ?? $machine->location_id;
                $machine->update([
                    'location_id' => $targetLocationId,
                ]);
            }
            $transfer->update(['status' => $data['decision'], 'reason' => $data['reason']]);
            ActivityLog::record($transfer, $data['decision'], $data);
        });

        return back()->with('success', 'Keputusan perpindahan disimpan.');
    }

    public function standby(Request $request, MachineStandby $standby, MachineStandbyService $service)
    {
        Access::require('inspections.verify');
        Access::object($standby);

        $data = $request->validate([
            'decision' => 'required|in:verified,cancelled',
            'reason' => 'required_if:decision,cancelled|nullable|string|max:2000',
        ], [
            'reason.required_if' => 'Alasan wajib diisi jika membatalkan status standby.',
        ]);

        $service->verify($standby, auth()->user(), $data['decision'], $data['reason'] ?? null);

        $msg = $data['decision'] === 'verified'
            ? 'Status standby mesin telah disetujui dan diverifikasi.'
            : 'Status standby dibatalkan. Mesin dikembalikan ke Beroperasi.';

        return back()->with('success', $msg);
    }
}
