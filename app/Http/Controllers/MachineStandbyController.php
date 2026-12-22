<?php

namespace App\Http\Controllers;

use App\Models\Machine;
use App\Models\MachineStandby;
use App\Services\Access;
use App\Services\MachineStandbyService;
use Illuminate\Http\Request;

class MachineStandbyController extends Controller
{
    public function store(Request $request, Machine $machine, MachineStandbyService $service)
    {
        Access::object($machine);
        abort_unless($service->canOperateMachineStandby(auth()->user(), $machine), 403, 'Anda tidak memiliki izin mengatur status standby untuk mesin ini.');
        abort_unless($machine->active, 422, 'Mesin nonaktif tidak dapat diubah ke standby.');

        $data = $request->validate([
            'reason' => 'required|string|max:1000',
        ], [
            'reason.required' => 'Alasan standby wajib diisi.',
        ]);

        $standby = $service->markStandby($machine, auth()->user(), $data['reason']);

        $startLabel = $standby->started_on->isToday()
            ? 'mulai hari ini'
            : 'mulai '.$standby->started_on->format('d/m/Y').' (karena pemeriksaan hari ini sudah dikirim)';

        $verifLabel = $standby->verification_status === MachineStandby::STATUS_VERIFIED
            ? 'Status langsung terverifikasi.'
            : 'Tercatat untuk diketahui/diverifikasi oleh Maintenance.';

        return back()->with('success', "Mesin {$machine->code} ditandai Standby {$startLabel}. {$verifLabel}");
    }

    public function resume(Request $request, Machine $machine, MachineStandbyService $service)
    {
        Access::object($machine);
        abort_unless($service->canOperateMachineStandby(auth()->user(), $machine), 403, 'Anda tidak memiliki izin mengaktifkan kembali mesin ini.');

        $data = $request->validate([
            'resume_note' => 'nullable|string|max:1000',
        ]);

        $service->resume($machine, auth()->user(), $data['resume_note'] ?? null);

        return back()->with('success', "Mesin {$machine->code} diaktifkan kembali ke status Beroperasi.");
    }
}
