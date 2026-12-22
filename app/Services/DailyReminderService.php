<?php

namespace App\Services;

use App\Models\Machine;
use App\Models\ReminderSetting;
use App\Models\User;
use Illuminate\Support\Carbon;

class DailyReminderService
{
    public function statusFor(User $user, ?Carbon $now = null): array
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        $now = ($now ? $now->copy() : now())->timezone($tz);
        $today = $now->copy()->startOfDay();

        $setting = ReminderSetting::forBranch($user->branch_id);
        $weekdays = $setting->activeWeekdays();
        $currentHm = $now->format('H:i');

        $isEligible = $this->isEligibleTarget($user);
        $inWeekday = in_array($now->dayOfWeekIso, $weekdays, true);
        $inTimeWindow = $currentHm >= $setting->start_time && $currentHm <= $setting->end_time;

        $dueTotal = 0;
        $standbyCount = 0;
        $completedCount = 0;
        $draftCount = 0;
        $uncheckedCount = 0;
        $pendingCount = 0;
        $sampleMachines = [];
        $scopeLabel = $user->location?->name ?? $user->department?->name ?? '';

        if ($isEligible) {
            $machines = $this->scopedMachines($user, $today);
            $standbyCount = $machines->filter(fn (Machine $m) => $m->isStandbyOn($today))->count();
            $dueMachines = $machines->filter(
                fn (Machine $m) => ! $m->isStandbyOn($today) && $m->schedules->contains(
                    fn ($s) => $s->period === 'daily' && $s->dueOn($today)
                )
            );

            $dueTotal = $dueMachines->count();

            foreach ($dueMachines as $machine) {
                $dailyInspections = $machine->inspections->where('period', 'daily');
                $submitted = $dailyInspections->contains(fn ($i) => $i->status !== 'draft');
                if ($submitted) {
                    $completedCount++;

                    continue;
                }

                $hasDraft = $dailyInspections->contains(fn ($i) => $i->status === 'draft');
                if ($hasDraft) {
                    $draftCount++;
                } else {
                    $uncheckedCount++;
                }

                if (count($sampleMachines) < 5) {
                    $sampleMachines[] = [
                        'id' => $machine->id,
                        'code' => $machine->code,
                        'name' => $machine->name,
                        'status' => $hasDraft ? 'draft' : 'unchecked',
                    ];
                }
            }

            $pendingCount = $uncheckedCount + $draftCount;
        }

        $shouldRemind = $isEligible
            && $setting->enabled
            && $inWeekday
            && $inTimeWindow
            && $pendingCount > 0;

        $body = $this->buildMessage($setting, $pendingCount, $dueTotal, $draftCount, $scopeLabel, $sampleMachines);

        return [
            'eligible' => $isEligible,
            'should_remind' => $shouldRemind,
            'in_weekday' => $inWeekday,
            'in_time_window' => $inTimeWindow,
            'today' => $today->toDateString(),
            'server_time' => $now->format('H:i'),
            'scope_label' => $scopeLabel,
            'due_total' => $dueTotal,
            'standby_count' => $standbyCount,
            'completed_count' => $completedCount,
            'draft_count' => $draftCount,
            'unchecked_count' => $uncheckedCount,
            'pending_count' => $pendingCount,
            'sample_machines' => $sampleMachines,
            'title' => $setting->title ?: 'Pengingat Pemeriksaan Harian',
            'body' => $body,
            'urls' => [
                'scan' => route('daily'),
                'my_assets' => route('my-assets', ['status' => 'pending']),
            ],
            'config' => [
                'enabled' => (bool) $setting->enabled,
                'start_time' => $setting->start_time,
                'end_time' => $setting->end_time,
                'repeat_minutes' => max(5, (int) $setting->repeat_minutes),
                'weekdays' => $weekdays,
                'sound_enabled' => (bool) $setting->sound_enabled,
            ],
        ];
    }

    public function isEligibleTarget(User $user): bool
    {
        if (! $user->active) {
            return false;
        }

        if (! $user->can('inspections.scan')) {
            return false;
        }

        return (bool) ($user->location_id || $user->department_id);
    }

    private function scopedMachines(User $user, Carbon $today)
    {
        $query = Machine::query()
            ->where('active', true)
            ->with([
                'schedules' => fn ($sq) => $sq->where('period', 'daily')->where('active', true),
                'inspections' => fn ($iq) => $iq->whereDate('inspection_date', $today)->where('period', 'daily'),
                'standbys' => fn ($stq) => $stq->activeOn($today),
            ])
            ->orderBy('code');

        if ($user->branch_id) {
            $query->where('branch_id', $user->branch_id);
        }

        if ($user->location_id) {
            $query->where('location_id', $user->location_id);
        } elseif ($user->department_id) {
            $query->where('department_id', $user->department_id);
        }

        return $query->get();
    }

    private function buildMessage(
        ReminderSetting $setting,
        int $pendingCount,
        int $dueTotal,
        int $draftCount,
        string $scopeLabel,
        array $sampleMachines
    ): string {
        if ($pendingCount <= 0) {
            return 'Seluruh pemeriksaan harian mesin untuk hari ini sudah selesai.';
        }

        $areaText = $scopeLabel !== '' ? " di {$scopeLabel}" : '';
        $draftText = $draftCount > 0 ? " (termasuk {$draftCount} draft belum dikirim)" : '';
        $summary = "Masih ada {$pendingCount} dari {$dueTotal} mesin{$areaText} yang belum selesai diperiksa hari ini{$draftText}.";

        if (! empty($sampleMachines)) {
            $codes = array_map(fn ($m) => $m['code'], array_slice($sampleMachines, 0, 3));
            $more = $pendingCount > count($codes) ? ', dan lainnya' : '';
            $summary .= ' Mesin: '.implode(', ', $codes).$more.'.';
        }

        $custom = trim((string) ($setting->message ?? ''));
        if ($custom !== '') {
            return $custom.' '.$summary;
        }

        return $summary;
    }
}
