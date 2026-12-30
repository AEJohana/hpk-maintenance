<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Machine;
use App\Models\PmForm;
use App\Models\PmReport;
use App\Models\PmSchedule;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PmScheduleService
{
    /**
     * Floating Schedule: dipanggil otomatis saat teknisi menekan Submit pada laporan PM.
     * - Jika jadwal sudah ada: simpan `previous_due_date`, lalu geser `next_due_date`
     *   = tanggal pemeriksaan aktual + interval periode (1B/3B/6B/1T).
     * - Jika jadwal belum ada: otomatis buat jadwal baru dari tanggal submit ini.
     */
    public function advanceOnSubmit(PmReport $report): PmSchedule
    {
        $completedDate = ($report->inspection_date
            ? $report->inspection_date->copy()
            : ($report->submitted_at ? $report->submitted_at->copy() : now()))
            ->startOfDay();

        $nextDueDate = PmSchedule::addPeriodToDate($completedDate, $report->period);

        $schedule = PmSchedule::query()
            ->where('machine_id', $report->machine_id)
            ->where('pm_form_id', $report->pm_form_id)
            ->where('period', $report->period)
            ->lockForUpdate()
            ->first();

        if ($schedule) {
            $previousDue = $schedule->next_due_date?->toDateString();
            $schedule->forceFill([
                'previous_due_date' => $previousDue,
                'next_due_date' => $nextDueDate->toDateString(),
                'last_completed_date' => $completedDate->toDateString(),
                'last_report_id' => $report->id,
                'active' => true,
            ])->save();
        } else {
            $schedule = PmSchedule::create([
                'branch_id' => $report->branch_id,
                'machine_id' => $report->machine_id,
                'pm_form_id' => $report->pm_form_id,
                'period' => $report->period,
                'next_due_date' => $nextDueDate->toDateString(),
                'previous_due_date' => null,
                'last_completed_date' => $completedDate->toDateString(),
                'last_report_id' => $report->id,
                'active' => true,
            ]);
        }

        ActivityLog::record($schedule, 'pm_schedule_advanced_on_submit', [
            'report_code' => $report->report_code,
            'period' => $report->period,
            'completed_date' => $completedDate->toDateString(),
            'previous_due_date' => $schedule->previous_due_date?->toDateString(),
            'next_due_date' => $schedule->next_due_date?->toDateString(),
        ]);

        return $schedule;
    }

    /**
     * Auto-Revert saat laporan PM Ditolak pada Tahap 1 (Pemeriksaan) atau Tahap 2 (Persetujuan):
     * mengembalikan `next_due_date` ke `previous_due_date` selama `last_report_id`
     * masih menunjuk ke laporan yang ditolak tersebut.
     */
    public function revertOnReject(PmReport $report): ?PmSchedule
    {
        $schedule = PmSchedule::query()
            ->where('machine_id', $report->machine_id)
            ->where('pm_form_id', $report->pm_form_id)
            ->where('period', $report->period)
            ->lockForUpdate()
            ->first();

        if (! $schedule || (int) $schedule->last_report_id !== (int) $report->id) {
            return null;
        }

        if (! $schedule->previous_due_date) {
            return null;
        }

        $revertedFrom = $schedule->next_due_date?->toDateString();
        $restoredDue = $schedule->previous_due_date->toDateString();

        $schedule->forceFill([
            'next_due_date' => $restoredDue,
            'previous_due_date' => null,
        ])->save();

        ActivityLog::record($schedule, 'pm_schedule_reverted_on_reject', [
            'report_code' => $report->report_code,
            'reverted_from' => $revertedFrom,
            'restored_due_date' => $restoredDue,
        ]);

        return $schedule;
    }

    /**
     * Penjadwalan massal untuk sekelompok mesin pada 1 `(pm_form_id, period)`.
     *
     * Mode yang didukung:
     * - `exact_date`: tetapkan seluruh mesin ke 1 tanggal spesifik (`due_date`)
     * - `week_slot`: tetapkan seluruh mesin ke awal Minggu 1/2/3/4 pada (`year`, `month`, `week`)
     * - `distribute_4_weeks`: bagi rata mesin (urut kode) ke Minggu 1–4 pada (`year`, `month`),
     *   atau bila `spread_across_period = true`, sebar rata ke seluruh minggu dalam 1 siklus periode.
     *
     * @param  array<int, int>  $machineIds
     * @param  array<string, mixed>  $params
     */
    public function bulkSchedule(
        int $branchId,
        array $machineIds,
        int $pmFormId,
        string $period,
        string $mode,
        array $params,
        User $actor
    ): int {
        $machineIds = array_values(array_unique(array_map('intval', $machineIds)));
        if ($machineIds === []) {
            return 0;
        }

        $machines = Machine::query()
            ->where('branch_id', $branchId)
            ->where('active', true)
            ->whereIn('id', $machineIds)
            ->orderBy('code')
            ->get(['id', 'code']);

        if ($machines->isEmpty()) {
            return 0;
        }

        $slots = $this->resolveTargetDateSlots($mode, $period, $params);
        $notes = trim((string) ($params['notes'] ?? '')) ?: null;

        return DB::transaction(function () use ($branchId, $machines, $pmFormId, $period, $slots, $notes, $mode, $actor): int {
            $count = 0;
            $slotCount = count($slots);

            foreach ($machines->values() as $idx => $machine) {
                $dueDate = $slots[$idx % $slotCount]->toDateString();

                $attrs = [
                    'branch_id' => $branchId,
                    'next_due_date' => $dueDate,
                    'active' => true,
                ];
                if ($notes !== null) {
                    $attrs['notes'] = $notes;
                }

                PmSchedule::updateOrCreate(
                    [
                        'machine_id' => $machine->id,
                        'pm_form_id' => $pmFormId,
                        'period' => $period,
                    ],
                    $attrs
                );
                $count++;
            }

            $form = PmForm::find($pmFormId);
            if ($form) {
                ActivityLog::record($form, 'pm_schedules_bulk_updated', [
                    'actor' => $actor->name,
                    'period' => $period,
                    'mode' => $mode,
                    'scheduled_count' => $count,
                    'slots' => array_map(fn (Carbon $d) => $d->toDateString(), $slots),
                ]);
            }

            return $count;
        });
    }

    /**
     * Membuat jadwal awal otomatis (dibagi rata ke Minggu 1–4) untuk seluruh relasi
     * `(mesin, form PM, periode)` aktif yang belum memiliki jadwal di `trnks_pm_schedules`.
     * Tidak menimpa jadwal yang sudah ada.
     */
    public function autoGenerateMissing(
        int $branchId,
        int $year,
        int $month,
        bool $spreadAcrossPeriod,
        User $actor
    ): int {
        $forms = PmForm::query()
            ->where('branch_id', $branchId)
            ->where('active', true)
            ->with(['machines' => fn ($q) => $q->where('mstrs_machines.active', true)->wherePivot('active', true)->orderBy('mstrs_machines.code')])
            ->orderBy('name')
            ->get();

        $existingKeys = PmSchedule::query()
            ->where('branch_id', $branchId)
            ->get(['machine_id', 'pm_form_id', 'period'])
            ->mapWithKeys(fn (PmSchedule $s) => ["{$s->machine_id}:{$s->pm_form_id}:{$s->period}" => true])
            ->all();

        $totalCreated = 0;

        foreach ($forms as $form) {
            if ($form->machines->isEmpty()) {
                continue;
            }

            foreach ($form->supportedPeriodsList() as $period) {
                $missingMachineIds = [];
                foreach ($form->machines as $machine) {
                    $k = "{$machine->id}:{$form->id}:{$period}";
                    if (! isset($existingKeys[$k])) {
                        $missingMachineIds[] = $machine->id;
                        $existingKeys[$k] = true;
                    }
                }

                if ($missingMachineIds === []) {
                    continue;
                }

                $totalCreated += $this->bulkSchedule(
                    $branchId,
                    $missingMachineIds,
                    $form->id,
                    $period,
                    'distribute_4_weeks',
                    [
                        'year' => $year,
                        'month' => $month,
                        'spread_across_period' => $spreadAcrossPeriod,
                    ],
                    $actor
                );
            }
        }

        return $totalCreated;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<int, Carbon>
     */
    private function resolveTargetDateSlots(string $mode, string $period, array $params): array
    {
        if ($mode === 'exact_date' && ! empty($params['due_date'])) {
            return [Carbon::parse((string) $params['due_date'])->startOfDay()];
        }

        $year = (int) ($params['year'] ?? now()->year);
        $month = max(1, min(12, (int) ($params['month'] ?? now()->month)));

        if ($mode === 'week_slot') {
            $week = max(1, min(4, (int) ($params['week'] ?? 1)));

            return [PmSchedule::weekDateRange($year, $month, $week)['start']];
        }

        // distribute_4_weeks
        $spreadAcrossPeriod = ! empty($params['spread_across_period']);
        $monthSpan = $spreadAcrossPeriod ? PmSchedule::periodMonths($period) : 1;
        $baseMonth = Carbon::create($year, $month, 1)->startOfDay();

        $slots = [];
        for ($mOffset = 0; $mOffset < $monthSpan; $mOffset++) {
            $target = $baseMonth->copy()->addMonthsNoOverflow($mOffset);
            for ($w = 1; $w <= 4; $w++) {
                $slots[] = PmSchedule::weekDateRange($target->year, $target->month, $w)['start'];
            }
        }

        return $slots;
    }
}
