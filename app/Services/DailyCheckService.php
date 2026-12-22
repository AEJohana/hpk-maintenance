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
            $inspection = Inspection::create([
                'machine_id' => $machine->id,
                'department_id' => auth()->user()->department_id,
                'owner_department_id' => $machine->department_id,
                'user_id' => auth()->id(),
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

    public function requestTransfer(Machine $machine): ?TransferRequest
    {
        // Caller holds the machine row lock; this also serializes different submitting accounts.
        $user = auth()->user();
        $targetDeptId = $user->department_id ?? $machine->department_id;
        $targetLocId = $user->location_id;

        $deptChanged = (int) $machine->department_id !== (int) $targetDeptId;
        $locChanged = $targetLocId && (int) $machine->location_id !== (int) $targetLocId;

        if (! $deptChanged && ! $locChanged) {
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
            'from_department_id' => $machine->department_id,
            'to_department_id' => $targetDeptId,
            'from_location_id' => $machine->location_id,
            'to_location_id' => $targetLocId,
            'user_id' => $user->id,
            'status' => 'pending',
        ]);

        ActivityLog::record($transfer, 'transfer_requested', [
            'from_department_id' => $machine->department_id,
            'to_department_id' => $targetDeptId,
            'from_location_id' => $machine->location_id,
            'to_location_id' => $targetLocId,
        ]);

        return $transfer;
    }
}
