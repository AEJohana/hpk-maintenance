<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Inspection;
use App\Models\Machine;
use App\Models\MachineStandby;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class MachineStandbyService
{
    public static function isStandbyStatusLabel(?string $status): bool
    {
        $clean = strtolower(trim((string) $status));

        return in_array($clean, ['stand by', 'standby'], true);
    }

    /**
     * Admin, Master Data (machines.update), and Verifier (inspections.verify)
     * can directly set/resume standby on any machine in their branch with auto-verification.
     */
    public function canManageDirectly(User $user): bool
    {
        if (! $user->active) {
            return false;
        }

        return $user->is_admin
            || $user->can('machines.update')
            || $user->can('inspections.verify');
    }

    /**
     * Direct managers can operate standby on any machine in their branch.
     * PIC Line / daily operators can operate standby on machines in their assigned line/department.
     */
    public function canOperateMachineStandby(User $user, Machine $machine): bool
    {
        if (! $user->active) {
            return false;
        }

        if (! $user->is_admin && $user->branch_id && $machine->branch_id && (int) $user->branch_id !== (int) $machine->branch_id) {
            return false;
        }

        if ($this->canManageDirectly($user)) {
            return true;
        }

        if (! $user->can('inspections.scan')) {
            return false;
        }

        if ($user->location_id) {
            return (int) $machine->location_id === (int) $user->location_id;
        }

        if ($user->department_id) {
            return (int) $machine->department_id === (int) $user->department_id;
        }

        return false;
    }

    public function markStandby(Machine $machine, User $actor, string $reason, ?Carbon $startDate = null): MachineStandby
    {
        $reason = trim($reason);
        $today = today();

        return DB::transaction(function () use ($machine, $actor, $reason, $startDate, $today) {
            $lockedMachine = Machine::whereKey($machine->id)->lockForUpdate()->firstOrFail();

            $existing = MachineStandby::where('machine_id', $lockedMachine->id)
                ->ongoing()
                ->lockForUpdate()
                ->first();

            $direct = $this->canManageDirectly($actor);

            if ($existing) {
                $updates = ['reason' => $reason];
                if ($direct && $existing->verification_status === MachineStandby::STATUS_PENDING) {
                    $updates['verification_status'] = MachineStandby::STATUS_VERIFIED;
                    $updates['verified_by'] = $actor->id;
                    $updates['verified_at'] = now();
                    $updates['verification_note'] = 'Diverifikasi langsung saat pembaruan status standby.';
                }
                $existing->update($updates);

                if ($existing->started_on->lte($today) && ! self::isStandbyStatusLabel($lockedMachine->machine_status)) {
                    $lockedMachine->update(['machine_status' => 'Stand by']);
                }

                ActivityLog::record($existing, 'machine_standby_updated', [
                    'machine_code' => $lockedMachine->code,
                    'reason' => $reason,
                ]);

                return $existing->fresh();
            }

            if ($startDate) {
                $effectiveStart = $startDate->copy()->startOfDay();
            } else {
                $hasSubmittedToday = Inspection::where('machine_id', $lockedMachine->id)
                    ->whereDate('inspection_date', $today)
                    ->where('period', 'daily')
                    ->where('status', '!=', 'draft')
                    ->exists();

                $effectiveStart = $hasSubmittedToday ? $today->copy()->addDay() : $today->copy();
            }

            $standby = MachineStandby::create([
                'branch_id' => $lockedMachine->branch_id,
                'machine_id' => $lockedMachine->id,
                'started_on' => $effectiveStart->toDateString(),
                'ended_on' => null,
                'reason' => $reason,
                'set_by' => $actor->id,
                'verification_status' => $direct ? MachineStandby::STATUS_VERIFIED : MachineStandby::STATUS_PENDING,
                'verified_by' => $direct ? $actor->id : null,
                'verified_at' => $direct ? now() : null,
                'verification_note' => $direct ? 'Ditetapkan langsung oleh Admin / Maintenance.' : null,
            ]);

            if ($effectiveStart->lte($today)) {
                $lockedMachine->update(['machine_status' => 'Stand by']);
            }

            ActivityLog::record($standby, 'machine_standby_started', [
                'machine_id' => $lockedMachine->id,
                'machine_code' => $lockedMachine->code,
                'started_on' => $standby->started_on->toDateString(),
                'reason' => $reason,
                'verification_status' => $standby->verification_status,
            ]);

            return $standby;
        });
    }

    public function resume(Machine $machine, User $actor, ?string $note = null, ?Carbon $resumeDate = null): ?MachineStandby
    {
        $resumeDay = ($resumeDate ? $resumeDate->copy() : today())->startOfDay();
        $cleanNote = trim((string) $note) ?: null;

        return DB::transaction(function () use ($machine, $actor, $cleanNote, $resumeDay) {
            $lockedMachine = Machine::whereKey($machine->id)->lockForUpdate()->firstOrFail();

            $activeStandbys = MachineStandby::where('machine_id', $lockedMachine->id)
                ->ongoing()
                ->lockForUpdate()
                ->get();

            $lastClosed = null;

            foreach ($activeStandbys as $standby) {
                $startDay = $standby->started_on->copy()->startOfDay();

                if ($startDay->gte($resumeDay)) {
                    // Started today (or scheduled tomorrow) and resumed same day -> cancel so today is NOT marked SB
                    $standby->update([
                        'ended_on' => $resumeDay->toDateString(),
                        'resumed_by' => $actor->id,
                        'resumed_at' => now(),
                        'resume_note' => $cleanNote,
                        'verification_status' => MachineStandby::STATUS_CANCELLED,
                    ]);
                } else {
                    // Started earlier -> standby ended yesterday; today becomes an active operating day
                    $standby->update([
                        'ended_on' => $resumeDay->copy()->subDay()->toDateString(),
                        'resumed_by' => $actor->id,
                        'resumed_at' => now(),
                        'resume_note' => $cleanNote,
                    ]);
                }

                ActivityLog::record($standby, 'machine_standby_resumed', [
                    'machine_id' => $lockedMachine->id,
                    'machine_code' => $lockedMachine->code,
                    'ended_on' => $standby->ended_on?->toDateString(),
                    'verification_status' => $standby->verification_status,
                    'resume_note' => $cleanNote,
                ]);

                $lastClosed = $standby;
            }

            if (self::isStandbyStatusLabel($lockedMachine->machine_status)) {
                $lockedMachine->update(['machine_status' => 'Beroperasi']);
            }

            return $lastClosed;
        });
    }

    public function verify(MachineStandby $standby, User $actor, string $decision, ?string $note = null): MachineStandby
    {
        $cleanNote = trim((string) $note) ?: null;

        return DB::transaction(function () use ($standby, $actor, $decision, $cleanNote) {
            $lockedStandby = MachineStandby::whereKey($standby->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedStandby->verification_status === MachineStandby::STATUS_PENDING, 409, 'Status standby sudah diputuskan sebelumnya.');

            $lockedMachine = Machine::whereKey($lockedStandby->machine_id)->lockForUpdate()->firstOrFail();

            if ($decision === MachineStandby::STATUS_VERIFIED) {
                $lockedStandby->update([
                    'verification_status' => MachineStandby::STATUS_VERIFIED,
                    'verified_by' => $actor->id,
                    'verified_at' => now(),
                    'verification_note' => $cleanNote,
                ]);

                ActivityLog::record($lockedStandby, 'machine_standby_verified', [
                    'machine_id' => $lockedMachine->id,
                    'machine_code' => $lockedMachine->code,
                    'note' => $cleanNote,
                ]);
            } else {
                $lockedStandby->update([
                    'verification_status' => MachineStandby::STATUS_CANCELLED,
                    'ended_on' => today()->toDateString(),
                    'verified_by' => $actor->id,
                    'verified_at' => now(),
                    'verification_note' => $cleanNote,
                ]);

                $hasOtherOngoing = MachineStandby::where('machine_id', $lockedMachine->id)
                    ->where('id', '!=', $lockedStandby->id)
                    ->ongoing()
                    ->exists();

                if (! $hasOtherOngoing && self::isStandbyStatusLabel($lockedMachine->machine_status)) {
                    $lockedMachine->update(['machine_status' => 'Beroperasi']);
                }

                ActivityLog::record($lockedStandby, 'machine_standby_cancelled', [
                    'machine_id' => $lockedMachine->id,
                    'machine_code' => $lockedMachine->code,
                    'reason' => $cleanNote,
                ]);
            }

            return $lockedStandby->fresh();
        });
    }

    public function syncFromMachineStatus(Machine $machine, User $actor, ?string $reason = null): void
    {
        $isStandby = self::isStandbyStatusLabel($machine->machine_status);
        $hasOngoing = MachineStandby::where('machine_id', $machine->id)->ongoing()->exists();

        if ($isStandby && ! $hasOngoing) {
            $this->markStandby(
                $machine,
                $actor,
                $reason ?: 'Diubah ke Stand by melalui Administrasi Master Mesin'
            );
        } elseif (! $isStandby && $hasOngoing) {
            $this->resume(
                $machine,
                $actor,
                'Status diubah ke '.($machine->machine_status ?: 'Beroperasi').' melalui Administrasi Master Mesin'
            );
        }
    }

    /**
     * Build map of standby days in a given month: [dayNumber => ['standby_id' => ..., 'reason' => ..., 'verification_status' => ...]]
     * Ongoing standby periods are capped at today() so future dates are not prematurely shaded as SB.
     */
    public function standbyMapForMonth(Machine $machine, int $year, int $month, ?Carbon $asOf = null): array
    {
        $monthStart = Carbon::create($year, $month, 1)->startOfDay();
        $monthEnd = $monthStart->copy()->endOfMonth()->startOfDay();
        $today = ($asOf ? $asOf->copy() : today())->startOfDay();

        $periods = MachineStandby::where('machine_id', $machine->id)
            ->notCancelled()
            ->whereDate('started_on', '<=', $monthEnd->toDateString())
            ->where(function ($q) use ($monthStart) {
                $q->whereNull('ended_on')
                    ->orWhereDate('ended_on', '>=', $monthStart->toDateString());
            })
            ->orderBy('started_on')
            ->get();

        $map = [];
        foreach ($periods as $period) {
            $start = $period->started_on->copy()->startOfDay();
            if ($start->lt($monthStart)) {
                $start = $monthStart->copy();
            }

            $rawEnd = $period->ended_on ? $period->ended_on->copy()->startOfDay() : $today->copy();
            $end = $rawEnd->gt($monthEnd) ? $monthEnd->copy() : $rawEnd;

            if ($end->lt($start)) {
                continue;
            }

            $cursor = $start->copy();
            while ($cursor->lte($end)) {
                $dayNum = (int) $cursor->day;
                $map[$dayNum] = [
                    'standby_id' => $period->id,
                    'reason' => $period->reason,
                    'verification_status' => $period->verification_status,
                ];
                $cursor->addDay();
            }
        }

        ksort($map);

        return $map;
    }
}
