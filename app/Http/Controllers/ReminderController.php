<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Machine;
use App\Models\PmReport;
use App\Models\PmSchedule;
use App\Models\ReminderSetting;
use App\Services\Access;
use App\Services\DailyReminderService;
use Illuminate\Http\Request;

class ReminderController extends Controller
{
    public function status(DailyReminderService $service)
    {
        $payload = $service->statusFor(auth()->user());

        return response()
            ->json($payload)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    public function edit(DailyReminderService $service)
    {
        $user = auth()->user();
        $canEditDaily = $user->is_admin || $user->can('schedules.update');
        $canEditPm = $canEditDaily || $user->can('pm.forms.manage') || $user->can('pm.approve');
        abort_unless($canEditDaily || $canEditPm, 403);

        $branchId = $this->resolveBranchId($user);
        $setting = ReminderSetting::forBranch($branchId);

        $today = today();
        $machines = Access::scope(Machine::query())
            ->select(['id', 'branch_id', 'active'])
            ->where('active', true)
            ->with([
                'schedules' => fn ($sq) => $sq->select(['id', 'machine_id', 'period', 'starts_on', 'weekdays', 'active'])->where('period', 'daily')->where('active', true),
                'inspections' => fn ($iq) => $iq->select(['id', 'machine_id', 'inspection_date', 'period', 'status'])->whereDate('inspection_date', $today)->where('period', 'daily'),
                'standbys' => fn ($stq) => $stq->select(['id', 'machine_id', 'started_on', 'ended_on', 'verification_status'])->activeOn($today),
            ])
            ->get();

        $dueToday = $machines->filter(
            fn (Machine $m) => ! $m->isStandbyOn($today) && $m->schedules->contains(fn ($s) => $s->dueOn($today))
        );
        $completedToday = $dueToday->filter(
            fn (Machine $m) => $m->inspections->contains(fn ($i) => $i->status !== 'draft')
        )->count();
        $pendingToday = $dueToday->count() - $completedToday;

        $weekdayLabels = [
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
            7 => 'Minggu',
        ];

        $repeatPresets = [15, 30, 45, 60, 90, 120];
        $pmLeadPresets = [3, 5, 7, 14];
        $pmRepeatPresets = [15, 30, 60, 120];
        $myStatus = $service->statusFor($user);

        // Ringkasan Preventive Maintenance untuk panel konfigurasi PM
        $pmLeadDays = max(1, min(30, (int) ($setting->pm_lead_days ?? 7)));
        $pmActiveScope = Access::scope(PmSchedule::query())
            ->where('active', true)
            ->whereHas('machine', fn ($mq) => $mq->where('active', true))
            ->whereHas('pmForm', fn ($fq) => $fq->where('active', true));

        $pmStats = [
            'overdue' => (clone $pmActiveScope)->whereDate('next_due_date', '<', $today->toDateString())->count(),
            'due_today' => (clone $pmActiveScope)->whereDate('next_due_date', '=', $today->toDateString())->count(),
            'upcoming' => (clone $pmActiveScope)
                ->whereDate('next_due_date', '>', $today->toDateString())
                ->whereDate('next_due_date', '<=', $today->copy()->addDays($pmLeadDays)->toDateString())
                ->count(),
            'waiting_examination' => Access::scope(PmReport::query())->where('status', PmReport::STATUS_WAITING_EXAMINATION)->count(),
            'waiting_approval' => Access::scope(PmReport::query())->where('status', PmReport::STATUS_WAITING_APPROVAL)->count(),
        ];

        return view('admin.reminders', compact(
            'setting',
            'weekdayLabels',
            'repeatPresets',
            'pmLeadPresets',
            'pmRepeatPresets',
            'dueToday',
            'completedToday',
            'pendingToday',
            'myStatus',
            'pmStats',
            'canEditDaily',
            'canEditPm'
        ));
    }

    public function updatePm(Request $request)
    {
        $user = auth()->user();
        abort_unless(
            $user->is_admin || $user->can('schedules.update') || $user->can('pm.forms.manage') || $user->can('pm.approve'),
            403
        );

        $validated = $request->validate([
            'pm_enabled' => 'nullable|boolean',
            'pm_lead_days' => 'required|integer|min:1|max:30',
            'pm_repeat_minutes' => 'required|integer|min:5|max:240',
            'pm_sound_enabled' => 'nullable|boolean',
            'pm_notify_approval' => 'nullable|boolean',
        ]);

        $branchId = $this->resolveBranchId($user);
        $pmPayload = [
            'pm_enabled' => $request->boolean('pm_enabled'),
            'pm_lead_days' => (int) $validated['pm_lead_days'],
            'pm_repeat_minutes' => (int) $validated['pm_repeat_minutes'],
            'pm_sound_enabled' => $request->boolean('pm_sound_enabled'),
            'pm_notify_approval' => $request->boolean('pm_notify_approval'),
        ];

        $existing = ReminderSetting::where('branch_id', $branchId)->first();
        if ($existing) {
            $existing->forceFill($pmPayload)->save();
            $setting = $existing;
        } else {
            $setting = ReminderSetting::create(array_merge(
                ReminderSetting::defaults($branchId),
                $pmPayload
            ));
        }

        ActivityLog::record($setting, 'pm_reminder_settings_updated', $pmPayload);

        return redirect()
            ->route('admin.reminders.edit')
            ->with('success', 'Pengaturan pengingat & notifikasi Preventive Maintenance berhasil disimpan.');
    }

    public function update(Request $request)
    {
        $user = auth()->user();
        abort_unless($user->is_admin || $user->can('schedules.update'), 403);

        $validated = $request->validate([
            'enabled' => 'nullable|boolean',
            'start_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'end_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'repeat_minutes' => 'required|integer|min:5|max:240',
            'weekdays' => 'required|array|min:1',
            'weekdays.*' => 'integer|between:1,7',
            'sound_enabled' => 'nullable|boolean',
            'title' => 'required|string|max:120',
            'message' => 'nullable|string|max:500',
        ], [
            'start_time.regex' => 'Jam mulai harus berformat HH:MM (contoh 07:30).',
            'end_time.regex' => 'Jam selesai harus berformat HH:MM (contoh 16:00).',
            'weekdays.required' => 'Pilih minimal satu hari aktif pengingat.',
        ]);

        if ($validated['end_time'] <= $validated['start_time']) {
            return back()
                ->withErrors(['end_time' => 'Jam selesai harus lebih besar dari jam mulai pagi.'])
                ->withInput();
        }

        $branchId = $this->resolveBranchId($user);
        $weekdays = array_values(array_unique(array_map('intval', $validated['weekdays'])));
        sort($weekdays);

        $payload = [
            'enabled' => $request->boolean('enabled'),
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
            'repeat_minutes' => (int) $validated['repeat_minutes'],
            'weekdays' => $weekdays,
            'sound_enabled' => $request->boolean('sound_enabled'),
            'title' => trim($validated['title']),
            'message' => trim((string) ($validated['message'] ?? '')) ?: null,
        ];

        $setting = ReminderSetting::updateOrCreate(
            ['branch_id' => $branchId],
            $payload
        );

        ActivityLog::record($setting, 'reminder_settings_updated', $payload);

        return redirect()
            ->route('admin.reminders.edit')
            ->with('success', 'Pengaturan pengingat pemeriksaan harian berhasil disimpan.');
    }

    private function resolveBranchId($user): ?int
    {
        if ($user->branch_id) {
            return (int) $user->branch_id;
        }

        return Branch::query()->orderBy('id')->value('id');
    }
}
