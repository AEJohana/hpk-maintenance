<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Inspection;
use App\Models\Machine;
use App\Models\TransferRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DailyCheckService
{
    public function open(Machine $machine, ?string $formHint = null): Inspection
    {
        return DB::transaction(function () use ($machine, $formHint) {
            $machine = Machine::whereKey($machine->id)->lockForUpdate()->firstOrFail();
            $existing = Inspection::where('machine_id', $machine->id)->whereDate('inspection_date', today())->where('period', 'daily')->first();
            if ($existing) {
                return $existing;
            }
            $scheduleQuery = $machine->schedules()->with('checklist')->where('period', 'daily');
            if (! empty($formHint) && $formHint !== '...') {
                $schedule = (clone $scheduleQuery)->whereHas('checklist', fn ($q) => $q->where('name', $formHint))->first()
                    ?? $scheduleQuery->first();
            } else {
                $schedule = $scheduleQuery->first();
            }
            if (! $machine->active || ! $schedule?->dueOn(today())) {
                throw ValidationException::withMessages(['machine' => 'Mesin tidak aktif atau tidak memiliki jadwal daily hari ini.']);
            }
            $user = auth()->user();
            $inspectionLocId = $user->hasLocation((int) $machine->location_id)
                ? $machine->location_id
                : ($user->primaryLocationId() ?? $machine->location_id);

            $inspection = Inspection::create([
                'machine_id' => $machine->id,
                'location_id' => $inspectionLocId,
                'owner_location_id' => $machine->location_id,
                'department_id' => null,
                'owner_department_id' => null,
                'user_id' => $user->id,
                'inspection_date' => today(),
                'snapshot' => [
                    'name' => $schedule->checklist->name,
                    'document_code' => $schedule->checklist->effectiveDocumentCode(),
                    'items' => ChecklistSchema::normalize($schedule->checklist->items ?? []),
                ],
            ]);
            ActivityLog::record($inspection, 'draft_created');

            return $inspection;
        });
    }

    public function requestTransfer(Machine $machine, ?int $targetLocationId = null): ?TransferRequest
    {
        // Caller holds the machine row lock; this also serializes different submitting accounts.
        $user = auth()->user();

        if ($user->hasLocation((int) $machine->location_id)) {
            return null;
        }

        $targetLocId = null;
        if ($targetLocationId && ($user->is_admin || $user->hasLocation($targetLocationId))) {
            $targetLocId = $targetLocationId;
        } else {
            $targetLocId = $user->primaryLocationId();
        }

        if (! $targetLocId || (int) $machine->location_id === (int) $targetLocId) {
            return null;
        }

        $existingPending = TransferRequest::where('machine_id', $machine->id)
            ->where('status', 'pending')
            ->first();
        if ($existingPending) {
            return $existingPending;
        }

        $transfer = TransferRequest::create([
            'machine_id' => $machine->id,
            'from_department_id' => null,
            'to_department_id' => null,
            'from_location_id' => $machine->location_id,
            'to_location_id' => $targetLocId,
            'user_id' => $user->id,
            'status' => 'pending',
        ]);

        ActivityLog::record($transfer, 'transfer_requested', [
            'from_location_id' => $machine->location_id,
            'to_location_id' => $targetLocId,
        ]);

        return $transfer;
    }
}
