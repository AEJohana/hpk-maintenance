<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Location;
use App\Models\Machine;
use App\Models\PmForm;
use App\Models\PmSchedule;
use App\Models\ReminderSetting;
use App\Models\User;
use App\Services\Access;
use App\Services\PmNotificationService;
use App\Services\PmScheduleService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class PmScheduleController extends Controller
{
    private const MONTH_NAMES_ID = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    public function index(Request $request)
    {
        Access::require('pm.view');

        $user = auth()->user();
        $today = today();

        $filters = $request->validate([
            'month' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'pm_form_id' => ['nullable', 'integer', 'exists:'.(new PmForm)->getTable().',id'],
            'period' => ['nullable', Rule::in(array_keys(config('pm.periods', [])))],
            'location_id' => ['nullable', 'integer', 'exists:'.(new Location)->getTable().',id'],
            'status' => ['nullable', Rule::in(array_keys(PmSchedule::statusLabels()))],
            'show_inactive' => ['nullable', 'boolean'],
            'q' => ['nullable', 'string', 'max:120'],
        ]);

        $monthStr = $filters['month'] ?? $today->format('Y-m');
        $monthDate = Carbon::createFromFormat('Y-m-d', $monthStr.'-01')->startOfDay();
        $year = $monthDate->year;
        $month = $monthDate->month;
        $monthStart = $monthDate->copy()->startOfMonth();
        $monthEnd = $monthDate->copy()->endOfMonth();
        $prevMonth = $monthDate->copy()->subMonthNoOverflow()->format('Y-m');
        $nextMonth = $monthDate->copy()->addMonthNoOverflow()->format('Y-m');
        $currentMonthStr = $today->format('Y-m');
        $isCurrentMonth = ($year === $today->year && $month === $today->month);
        $currentWeekOfMonth = $isCurrentMonth ? PmSchedule::weekOfMonth($today) : null;
        $monthLabel = (self::MONTH_NAMES_ID[$month] ?? $monthDate->format('F')).' '.$year;

        $branchId = $this->resolveBranchId($user);
        $setting = ReminderSetting::forBranch($branchId);
        $leadDays = max(1, min(30, (int) ($setting->pm_lead_days ?? 7)));
        $cutoffDate = $today->copy()->addDays($leadDays)->toDateString();

        // Statistik ringkas seluruh jadwal aktif di cabang
        $activeScope = Access::scope(PmSchedule::query())
            ->where('active', true)
            ->whereHas('machine', fn ($mq) => $mq->where('active', true))
            ->whereHas('pmForm', fn ($fq) => $fq->where('active', true));

        $stats = [
            'overdue' => (clone $activeScope)->whereDate('next_due_date', '<', $today->toDateString())->count(),
            'due_today' => (clone $activeScope)->whereDate('next_due_date', '=', $today->toDateString())->count(),
            'upcoming' => (clone $activeScope)
                ->whereDate('next_due_date', '>', $today->toDateString())
                ->whereDate('next_due_date', '<=', $cutoffDate)
                ->count(),
            'month_total' => (clone $activeScope)
                ->whereBetween('next_due_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
                ->count(),
            'unscheduled' => $this->countUnscheduledLinks($branchId),
        ];

        $showInactive = ! empty($filters['show_inactive']);

        $applyFilters = function ($query) use ($filters) {
            if (! empty($filters['pm_form_id'])) {
                $query->where('pm_form_id', (int) $filters['pm_form_id']);
            }
            if (! empty($filters['period'])) {
                $query->where('period', $filters['period']);
            }
            if (! empty($filters['location_id'])) {
                $locId = (int) $filters['location_id'];
                $query->whereHas('machine', fn ($mq) => $mq->where('location_id', $locId));
            }
            if (! empty($filters['q'])) {
                $term = trim($filters['q']);
                $query->where(function ($sq) use ($term) {
                    $sq->where('notes', 'like', "%{$term}%")
                        ->orWhereHas('machine', fn ($mq) => $mq
                            ->where('code', 'like', "%{$term}%")
                            ->orWhere('name', 'like', "%{$term}%")
                            ->orWhereHas('location', fn ($lq) => $lq->where('name', 'like', "%{$term}%"))
                        )
                        ->orWhereHas('pmForm', fn ($fq) => $fq->where('name', 'like', "%{$term}%"));
                });
            }
        };

        $eagerLoads = [
            'machine:id,code,name,brand,location_id,active',
            'machine.location:id,name',
            'machine.standbys' => fn ($sq) => $sq->activeOn($today),
            'pmForm:id,name,supported_periods',
            'lastReport:id,report_code,status,inspection_date',
        ];

        // Jadwal pada bulan terpilih
        $monthQuery = Access::scope(PmSchedule::query())
            ->whereBetween('next_due_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->whereHas('machine', fn ($mq) => $mq->where('active', true))
            ->whereHas('pmForm', fn ($fq) => $fq->where('active', true));

        if (! $showInactive) {
            $monthQuery->where('active', true);
        }
        $applyFilters($monthQuery);

        $monthSchedules = $monthQuery
            ->with($eagerLoads)
            ->orderBy('next_due_date')
            ->orderBy('id')
            ->get()
            ->sortBy(fn (PmSchedule $s) => sprintf(
                '%s|%s|%s',
                $s->next_due_date?->toDateString() ?? '9999-12-31',
                mb_strtolower($s->machine?->code ?? ''),
                $s->period
            ))
            ->values();

        if (! empty($filters['status'])) {
            $targetStatus = $filters['status'];
            $monthSchedules = $monthSchedules
                ->filter(fn (PmSchedule $s) => $s->statusFor($today, $leadDays) === $targetStatus)
                ->values();
        }

        // Pengelompokan 4 Minggu dalam 1 Bulan (Minggu 1: 1-7, Minggu 2: 8-14, Minggu 3: 15-21, Minggu 4: 22-akhir)
        $weeks = [];
        for ($w = 1; $w <= 4; $w++) {
            $range = PmSchedule::weekDateRange($year, $month, $w);
            $weeks[$w] = [
                'week' => $w,
                'label' => $range['label'],
                'start_day' => $range['start_day'],
                'end_day' => $range['end_day'],
                'is_current' => $currentWeekOfMonth === $w,
                'items' => collect(),
            ];
        }
        foreach ($monthSchedules as $schedule) {
            $w = $schedule->weekNumber();
            $weeks[$w]['items']->push($schedule);
        }

        // Jadwal terlambat dari bulan lain agar tidak tersembunyi saat melihat bulan ini / bulan depan
        $overdueOutsideMonth = collect();
        if (empty($filters['status']) || $filters['status'] === PmSchedule::STATUS_OVERDUE) {
            $overdueQuery = Access::scope(PmSchedule::query())
                ->where('active', true)
                ->whereDate('next_due_date', '<', $today->toDateString())
                ->where(function ($q) use ($monthStart, $monthEnd) {
                    $q->whereDate('next_due_date', '<', $monthStart->toDateString())
                        ->orWhereDate('next_due_date', '>', $monthEnd->toDateString());
                })
                ->whereHas('machine', fn ($mq) => $mq->where('active', true))
                ->whereHas('pmForm', fn ($fq) => $fq->where('active', true));

            $applyFilters($overdueQuery);

            $overdueOutsideMonth = $overdueQuery
                ->with($eagerLoads)
                ->orderBy('next_due_date')
                ->orderBy('id')
                ->get();
        }

        $forms = Access::scope(PmForm::query())
            ->where('active', true)
            ->withCount(['machines as active_machines_count' => fn ($mq) => $mq->where('mstrs_machines.active', true)->where('mstrs_pm_form_machines.active', true)])
            ->orderBy('name')
            ->get(['id', 'name', 'supported_periods']);

        $locations = Access::scope(Location::query())
            ->where('active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        $canManage = $this->canManageSchedules($user);
        $canScan = $user->can('pm.scan');
        $canConfigReminder = $this->canManageSchedules($user);

        $machines = $canManage
            ? Access::scope(Machine::query())
                ->where('active', true)
                ->with('location:id,name')
                ->orderBy('code')
                ->get(['id', 'code', 'name', 'location_id'])
            : collect();

        $periods = config('pm.periods', []);
        $statusLabels = PmSchedule::statusLabels();

        return view('pm.schedules.index', compact(
            'filters',
            'monthStr',
            'monthLabel',
            'prevMonth',
            'nextMonth',
            'currentMonthStr',
            'isCurrentMonth',
            'currentWeekOfMonth',
            'today',
            'setting',
            'leadDays',
            'stats',
            'weeks',
            'overdueOutsideMonth',
            'forms',
            'locations',
            'machines',
            'periods',
            'statusLabels',
            'canManage',
            'canScan',
            'canConfigReminder'
        ));
    }

    public function storeSingle(Request $request)
    {
        $user = auth()->user();
        abort_unless($this->canManageSchedules($user), 403);

        $validated = $request->validate([
            'machine_id' => ['required', 'integer', 'exists:'.(new Machine)->getTable().',id'],
            'pm_form_id' => ['required', 'integer', 'exists:'.(new PmForm)->getTable().',id'],
            'period' => ['required', Rule::in(array_keys(config('pm.periods', [])))],
            'next_due_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $machine = Machine::findOrFail((int) $validated['machine_id']);
        $form = PmForm::findOrFail((int) $validated['pm_form_id']);
        Access::object($machine);
        Access::object($form);

        if (! in_array($validated['period'], $form->supportedPeriodsList(), true)) {
            return back()
                ->withErrors(['period' => 'Periode yang dipilih tidak didukung oleh form PM ini.'])
                ->withInput();
        }

        $dueDate = Carbon::parse($validated['next_due_date'])->startOfDay();
        $branchId = $machine->branch_id ?? $form->branch_id ?? $this->resolveBranchId($user);

        $schedule = PmSchedule::updateOrCreate(
            [
                'machine_id' => $machine->id,
                'pm_form_id' => $form->id,
                'period' => $validated['period'],
            ],
            [
                'branch_id' => $branchId,
                'next_due_date' => $dueDate->toDateString(),
                'previous_due_date' => null,
                'active' => true,
                'notes' => trim((string) ($validated['notes'] ?? '')) ?: null,
            ]
        );

        ActivityLog::record($schedule, 'pm_schedule_saved', [
            'machine_code' => $machine->code,
            'form_name' => $form->name,
            'period' => $validated['period'],
            'next_due_date' => $dueDate->toDateString(),
        ]);

        return redirect()
            ->route('pm.schedules.index', ['month' => $dueDate->format('Y-m')])
            ->with('success', "Jadwal PM {$machine->code} ({$schedule->periodLabel()}) berhasil ditetapkan ke {$dueDate->format('d/m/Y')}.");
    }

    public function update(Request $request, PmSchedule $pmSchedule)
    {
        $user = auth()->user();
        abort_unless($this->canManageSchedules($user), 403);
        Access::object($pmSchedule);

        $validated = $request->validate([
            'next_due_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $oldDue = $pmSchedule->next_due_date?->toDateString();
        $newDue = Carbon::parse($validated['next_due_date'])->startOfDay();

        $pmSchedule->forceFill([
            'next_due_date' => $newDue->toDateString(),
            'previous_due_date' => null,
            'notes' => trim((string) ($validated['notes'] ?? '')) ?: null,
        ])->save();

        ActivityLog::record($pmSchedule, 'pm_schedule_updated', [
            'old_due_date' => $oldDue,
            'new_due_date' => $newDue->toDateString(),
            'notes' => $pmSchedule->notes,
        ]);

        return back()->with('success', "Jadwal PM berhasil diperbarui ke {$newDue->format('d/m/Y')} (Minggu {$pmSchedule->weekNumber()}).");
    }

    public function toggleActive(PmSchedule $pmSchedule)
    {
        $user = auth()->user();
        abort_unless($this->canManageSchedules($user), 403);
        Access::object($pmSchedule);

        $pmSchedule->forceFill(['active' => ! $pmSchedule->active])->save();

        ActivityLog::record($pmSchedule, 'pm_schedule_toggled', [
            'active' => $pmSchedule->active,
        ]);

        return back()->with('success', $pmSchedule->active ? 'Jadwal PM diaktifkan kembali.' : 'Jadwal PM dinonaktifkan.');
    }

    public function bulkAssign(Request $request, PmScheduleService $service)
    {
        $user = auth()->user();
        abort_unless($this->canManageSchedules($user), 403);

        $validated = $request->validate([
            'pm_form_id' => ['required', 'integer', 'exists:'.(new PmForm)->getTable().',id'],
            'period' => ['required', Rule::in(array_keys(config('pm.periods', [])))],
            'mode' => ['required', Rule::in(['exact_date', 'week_slot', 'distribute_4_weeks'])],
            'location_id' => ['nullable', 'integer', 'exists:'.(new Location)->getTable().',id'],
            'only_unscheduled' => ['nullable', 'boolean'],
            'due_date' => ['required_if:mode,exact_date', 'nullable', 'date'],
            'month' => ['required_unless:mode,exact_date', 'nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'week' => ['required_if:mode,week_slot', 'nullable', 'integer', 'between:1,4'],
            'spread_across_period' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $form = PmForm::findOrFail((int) $validated['pm_form_id']);
        Access::object($form);

        if (! in_array($validated['period'], $form->supportedPeriodsList(), true)) {
            return back()
                ->withErrors(['period' => 'Periode yang dipilih tidak didukung oleh form PM ini.'])
                ->withInput();
        }

        $machineQuery = $form->machines()
            ->where('mstrs_machines.active', true)
            ->wherePivot('active', true);

        if (! empty($validated['location_id'])) {
            $machineQuery->where('mstrs_machines.location_id', (int) $validated['location_id']);
        }

        $machineIds = $machineQuery->orderBy('mstrs_machines.code')->pluck('mstrs_machines.id')->all();

        if ($request->boolean('only_unscheduled') && $machineIds !== []) {
            $existing = PmSchedule::query()
                ->where('pm_form_id', $form->id)
                ->where('period', $validated['period'])
                ->whereIn('machine_id', $machineIds)
                ->pluck('machine_id')
                ->all();
            $machineIds = array_values(array_diff($machineIds, $existing));
        }

        if ($machineIds === []) {
            return back()
                ->withErrors(['pm_form_id' => 'Tidak ada mesin aktif yang memenuhi filter untuk dijadwalkan.'])
                ->withInput();
        }

        $targetMonthStr = $validated['month'] ?? today()->format('Y-m');
        if ($validated['mode'] === 'exact_date' && ! empty($validated['due_date'])) {
            $exact = Carbon::parse($validated['due_date']);
            $year = $exact->year;
            $month = $exact->month;
            $targetMonthStr = $exact->format('Y-m');
        } else {
            [$year, $month] = array_map('intval', explode('-', $targetMonthStr));
        }

        $branchId = (int) ($form->branch_id ?? $this->resolveBranchId($user));
        $count = $service->bulkSchedule(
            $branchId,
            $machineIds,
            $form->id,
            $validated['period'],
            $validated['mode'],
            [
                'due_date' => $validated['due_date'] ?? null,
                'year' => $year,
                'month' => $month,
                'week' => isset($validated['week']) ? (int) $validated['week'] : 1,
                'spread_across_period' => $request->boolean('spread_across_period'),
                'notes' => $validated['notes'] ?? null,
            ],
            $user
        );

        return redirect()
            ->route('pm.schedules.index', [
                'month' => $targetMonthStr,
                'pm_form_id' => $form->id,
                'period' => $validated['period'],
            ])
            ->with('success', "Berhasil mengatur jadwal PM untuk {$count} mesin pada {$form->name}.");
    }

    public function autoGenerate(Request $request, PmScheduleService $service)
    {
        $user = auth()->user();
        abort_unless($this->canManageSchedules($user), 403);

        $validated = $request->validate([
            'month' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'spread_across_period' => ['nullable', 'boolean'],
        ]);

        $targetMonthStr = $validated['month'] ?? today()->format('Y-m');
        [$year, $month] = array_map('intval', explode('-', $targetMonthStr));
        $branchId = (int) $this->resolveBranchId($user);

        $count = $service->autoGenerateMissing(
            $branchId,
            $year,
            $month,
            $request->boolean('spread_across_period'),
            $user
        );

        $msg = $count > 0
            ? "Berhasil membuat {$count} jadwal PM awal secara otomatis (dibagi rata Minggu 1-4)."
            : 'Seluruh relasi mesin dan form PM aktif sudah memiliki jadwal.';

        return redirect()
            ->route('pm.schedules.index', ['month' => $targetMonthStr])
            ->with('success', $msg);
    }

    public function notificationStatus(PmNotificationService $service)
    {
        $payload = $service->statusFor(auth()->user());

        return response()
            ->json($payload)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    private function canManageSchedules(User $user): bool
    {
        return $user->is_admin
            || $user->can('pm.forms.manage')
            || $user->can('pm.approve')
            || $user->can('schedules.update');
    }

    private function resolveBranchId(User $user): ?int
    {
        if ($user->branch_id) {
            return (int) $user->branch_id;
        }

        return Branch::query()->orderBy('id')->value('id');
    }

    private function countUnscheduledLinks(?int $branchId): int
    {
        if (! $branchId) {
            return 0;
        }

        $forms = PmForm::query()
            ->where('branch_id', $branchId)
            ->where('active', true)
            ->with(['machines' => fn ($q) => $q->where('mstrs_machines.active', true)->wherePivot('active', true)->select('mstrs_machines.id')])
            ->get(['id', 'supported_periods']);

        $existing = PmSchedule::query()
            ->where('branch_id', $branchId)
            ->get(['machine_id', 'pm_form_id', 'period'])
            ->mapWithKeys(fn (PmSchedule $s) => ["{$s->machine_id}:{$s->pm_form_id}:{$s->period}" => true])
            ->all();

        $missing = 0;
        foreach ($forms as $form) {
            $periods = $form->supportedPeriodsList();
            foreach ($form->machines as $machine) {
                foreach ($periods as $period) {
                    if (! isset($existing["{$machine->id}:{$form->id}:{$period}"])) {
                        $missing++;
                    }
                }
            }
        }

        return $missing;
    }
}
