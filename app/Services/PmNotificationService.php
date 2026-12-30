<?php

namespace App\Services;

use App\Models\PmReport;
use App\Models\PmSchedule;
use App\Models\ReminderSetting;
use App\Models\User;
use Illuminate\Support\Carbon;

class PmNotificationService
{
    /**
     * Status notifikasi Preventive Maintenance khusus tim Maintenance:
     * - Teknisi (`pm.scan` / `pm.create`): jadwal PM Terlambat, Hari Ini, & Akan Datang (H-N, default 7 hari).
     * - Pemeriksa (`pm.examine`): laporan PM menunggu Pemeriksaan (Tahap 1).
     * - Penyetuju (`pm.approve`): laporan PM menunggu Persetujuan Final (Tahap 2).
     *
     * Operator produksi (Daily Check tanpa modul PM) mengembalikan `eligible: false`.
     */
    public function statusFor(User $user, ?Carbon $now = null): array
    {
        $canInput = $user->active && ($user->can('pm.scan') || $user->can('pm.create'));
        $canExamine = $user->active && $user->can('pm.examine');
        $canApprove = $user->active && $user->can('pm.approve');

        if (! $canInput && ! $canExamine && ! $canApprove) {
            return $this->emptyResponse();
        }

        $tz = config('app.timezone', 'Asia/Jakarta');
        $now = ($now ? $now->copy() : now())->timezone($tz);
        $today = $now->copy()->startOfDay();

        $setting = ReminderSetting::forBranch($user->branch_id);
        $leadDays = max(1, min(30, (int) ($setting->pm_lead_days ?? 7)));
        $repeatMinutes = max(5, (int) ($setting->pm_repeat_minutes ?? 60));
        $soundEnabled = (bool) ($setting->pm_sound_enabled ?? true);
        $pmEnabled = (bool) ($setting->pm_enabled ?? true);
        $notifyApproval = (bool) ($setting->pm_notify_approval ?? true);

        $currentWeek = PmSchedule::weekOfMonth($today);
        $weekRange = PmSchedule::weekDateRange($today->year, $today->month, $currentWeek);

        $overdueCount = 0;
        $dueTodayCount = 0;
        $upcomingCount = 0;
        $thisWeekCount = 0;
        $scheduleItems = [];
        $scheduleFpParts = [];

        if ($canInput && $pmEnabled) {
            $cutoff = $today->copy()->addDays($leadDays);

            $schedules = Access::scope(PmSchedule::query())
                ->where('active', true)
                ->whereDate('next_due_date', '<=', $cutoff->toDateString())
                ->whereHas('machine', fn ($mq) => $mq->where('active', true))
                ->whereHas('pmForm', fn ($fq) => $fq->where('active', true))
                ->with([
                    'machine:id,code,name,location_id,active',
                    'machine.location:id,name',
                    'machine.standbys' => fn ($sq) => $sq->activeOn($today),
                    'pmForm:id,name',
                ])
                ->orderBy('next_due_date')
                ->orderBy('id')
                ->get();

            foreach ($schedules as $schedule) {
                $status = $schedule->statusFor($today, $leadDays);
                if ($status === PmSchedule::STATUS_OVERDUE) {
                    $overdueCount++;
                } elseif ($status === PmSchedule::STATUS_DUE_TODAY) {
                    $dueTodayCount++;
                } else {
                    $upcomingCount++;
                }

                if ($schedule->next_due_date && $schedule->next_due_date->between($weekRange['start'], $weekRange['end'])) {
                    $thisWeekCount++;
                }

                $scheduleFpParts[] = "s{$schedule->id}:{$schedule->next_due_date?->toDateString()}";

                if (count($scheduleItems) < 5) {
                    $daysDiff = $schedule->daysUntilDue($today);
                    $scheduleItems[] = [
                        'kind' => 'schedule',
                        'id' => $schedule->id,
                        'machine_code' => $schedule->machine?->code ?? '-',
                        'machine_name' => $schedule->machine?->name ?? 'Mesin',
                        'location' => $schedule->machine?->location?->name ?? '-',
                        'form_name' => $schedule->pmForm?->name ?? '-',
                        'period' => $schedule->period,
                        'period_label' => $schedule->periodLabel(),
                        'next_due_date' => $schedule->next_due_date?->format('d/m/Y'),
                        'week_of_month' => $schedule->weekNumber(),
                        'days_until_due' => $daysDiff,
                        'status' => $status,
                        'status_label' => $this->scheduleStatusBadgeLabel($status, $daysDiff),
                        'is_standby' => $schedule->machine ? $schedule->machine->isStandbyOn($today) : false,
                        'url' => route('pm.schedules.index', [
                            'month' => $schedule->next_due_date?->format('Y-m'),
                            'status' => $status === PmSchedule::STATUS_OVERDUE ? 'overdue' : null,
                        ]),
                    ];
                }
            }
        }

        $waitingExamCount = 0;
        $waitingApproveCount = 0;
        $approvalItems = [];
        $approvalFpParts = [];

        if ($notifyApproval && ($canExamine || $canApprove)) {
            $statuses = [];
            if ($canExamine) {
                $statuses[] = PmReport::STATUS_WAITING_EXAMINATION;
            }
            if ($canApprove) {
                $statuses[] = PmReport::STATUS_WAITING_APPROVAL;
            }

            $pendingReports = Access::scope(PmReport::query())
                ->whereIn('status', $statuses)
                ->with(['machine:id,code,name', 'pmForm:id,name'])
                ->latest('updated_at')
                ->get();

            foreach ($pendingReports as $report) {
                if ($report->status === PmReport::STATUS_WAITING_EXAMINATION) {
                    $waitingExamCount++;
                } elseif ($report->status === PmReport::STATUS_WAITING_APPROVAL) {
                    $waitingApproveCount++;
                }

                $approvalFpParts[] = "r{$report->id}:{$report->status}:".($report->updated_at?->timestamp ?? 0);

                if (count($approvalItems) < 5) {
                    $approvalItems[] = [
                        'kind' => 'approval',
                        'id' => $report->id,
                        'report_code' => $report->report_code,
                        'machine_code' => $report->machine_snapshot['code'] ?? ($report->machine?->code ?? '-'),
                        'machine_name' => $report->machine_snapshot['name'] ?? ($report->machine?->name ?? 'Mesin'),
                        'period_label' => $report->periodLabel(),
                        'status' => $report->status,
                        'status_label' => $report->status === PmReport::STATUS_WAITING_EXAMINATION
                            ? 'Perlu Pemeriksaan (Tahap 1)'
                            : 'Perlu Persetujuan (Tahap 2)',
                        'url' => route('pm.show', $report),
                    ];
                }
            }
        }

        $scheduleAlertTotal = $overdueCount + $dueTodayCount + $upcomingCount;
        $approvalTotal = $waitingExamCount + $waitingApproveCount;
        $hasNotifications = ($scheduleAlertTotal + $approvalTotal) > 0;
        $isUrgent = $overdueCount > 0 || $dueTodayCount > 0;

        // Sidebar badge menghitung antrean approval + jadwal terlambat/hari ini (yang butuh aksi segera)
        $badgeCount = $approvalTotal + $overdueCount + $dueTodayCount;

        // Gabungkan chip prioritas (approval + jadwal urgent lebih dulu, maksimal 4 chip)
        $combinedItems = array_slice(array_merge($approvalItems, $scheduleItems), 0, 4);

        $title = $this->buildTitle($overdueCount, $dueTodayCount, $upcomingCount, $approvalTotal, $leadDays);
        $body = $this->buildBody($overdueCount, $dueTodayCount, $upcomingCount, $currentWeek, $waitingExamCount, $waitingApproveCount, $leadDays, $scheduleItems, $approvalItems);

        $primaryTarget = $this->resolvePrimaryTarget($approvalTotal, $approvalItems, $scheduleAlertTotal, $overdueCount);
        $fingerprint = sha1(implode('|', array_merge(
            [$today->toDateString(), (string) $leadDays],
            array_slice($scheduleFpParts, 0, 50),
            array_slice($approvalFpParts, 0, 50)
        )));

        return [
            'eligible' => true,
            'has_notifications' => $hasNotifications,
            'is_urgent' => $isUrgent,
            'badge_count' => $badgeCount,
            'fingerprint' => $hasNotifications ? $fingerprint : '',
            'title' => $title,
            'body' => $body,
            'items' => $combinedItems,
            'schedule_summary' => [
                'enabled' => $canInput && $pmEnabled,
                'lead_days' => $leadDays,
                'current_week' => $currentWeek,
                'current_week_label' => $weekRange['label'],
                'overdue_count' => $overdueCount,
                'due_today_count' => $dueTodayCount,
                'upcoming_count' => $upcomingCount,
                'this_week_count' => $thisWeekCount,
                'total_alerts' => $scheduleAlertTotal,
            ],
            'approval_summary' => [
                'enabled' => $notifyApproval && ($canExamine || $canApprove),
                'waiting_examination' => $waitingExamCount,
                'waiting_approval' => $waitingApproveCount,
                'total' => $approvalTotal,
            ],
            'urls' => [
                'schedules' => route('pm.schedules.index'),
                'scan' => route('pm.scan'),
                'reports' => route('pm.index', ['status' => 'waiting_all']),
                'target' => $primaryTarget['url'],
                'primary_label' => $primaryTarget['label'],
            ],
            'config' => [
                'repeat_minutes' => $repeatMinutes,
                'sound_enabled' => $soundEnabled,
                'lead_days' => $leadDays,
            ],
        ];
    }

    private function scheduleStatusBadgeLabel(string $status, int $daysDiff): string
    {
        return match ($status) {
            PmSchedule::STATUS_OVERDUE => 'Terlambat '.abs($daysDiff).' hari',
            PmSchedule::STATUS_DUE_TODAY => 'Jatuh Tempo Hari Ini',
            PmSchedule::STATUS_UPCOMING => 'H-'.$daysDiff,
            default => 'Terjadwal',
        };
    }

    private function buildTitle(int $overdue, int $dueToday, int $upcoming, int $approvalTotal, int $leadDays): string
    {
        $parts = [];
        if ($approvalTotal > 0) {
            $parts[] = "{$approvalTotal} Approval PM";
        }
        $schedTotal = $overdue + $dueToday + $upcoming;
        if ($schedTotal > 0) {
            if ($overdue > 0) {
                $parts[] = "{$overdue} PM Terlambat";
            } elseif ($dueToday > 0) {
                $parts[] = "{$dueToday} PM Hari Ini";
            } else {
                $parts[] = "{$upcoming} Jadwal PM (H-{$leadDays})";
            }
        }

        return $parts !== [] ? 'Pengingat PM: '.implode(' · ', $parts) : 'Tidak ada pengingat PM';
    }

    private function buildBody(
        int $overdue,
        int $dueToday,
        int $upcoming,
        int $currentWeek,
        int $waitingExam,
        int $waitingApprove,
        int $leadDays,
        array $scheduleItems,
        array $approvalItems
    ): string {
        $sentences = [];

        if ($waitingExam > 0 || $waitingApprove > 0) {
            $aParts = [];
            if ($waitingExam > 0) {
                $aParts[] = "{$waitingExam} menunggu Pemeriksaan (Tahap 1)";
            }
            if ($waitingApprove > 0) {
                $aParts[] = "{$waitingApprove} menunggu Persetujuan (Tahap 2)";
            }
            $firstApp = $approvalItems[0] ?? null;
            $refHint = $firstApp ? " ({$firstApp['report_code']} · {$firstApp['machine_code']})" : '';
            $sentences[] = 'Antrean Approval PM: '.implode(', ', $aParts).$refHint.'.';
        }

        $schedTotal = $overdue + $dueToday + $upcoming;
        if ($schedTotal > 0) {
            $sParts = [];
            if ($overdue > 0) {
                $sParts[] = "{$overdue} terlambat";
            }
            if ($dueToday > 0) {
                $sParts[] = "{$dueToday} hari ini";
            }
            if ($upcoming > 0) {
                $sParts[] = "{$upcoming} akan datang dalam {$leadDays} hari";
            }
            $sampleCodes = array_map(fn ($i) => $i['machine_code'], array_slice($scheduleItems, 0, 3));
            $more = $schedTotal > count($sampleCodes) ? ', dll.' : '.';
            $sentences[] = "Jadwal PM (Minggu {$currentWeek}): ".implode(', ', $sParts).' - Mesin: '.implode(', ', $sampleCodes).$more;
        }

        return implode(' ', $sentences);
    }

    /**
     * @return array{url: string, label: string}
     */
    private function resolvePrimaryTarget(int $approvalTotal, array $approvalItems, int $scheduleAlertTotal, int $overdueCount): array
    {
        if ($approvalTotal > 0 && $scheduleAlertTotal === 0) {
            if ($approvalTotal === 1 && ! empty($approvalItems[0]['url'])) {
                return ['url' => $approvalItems[0]['url'], 'label' => 'Proses Approval PM'];
            }

            return ['url' => route('pm.index', ['status' => 'waiting_all']), 'label' => 'Buka Antrean Approval PM'];
        }

        if ($overdueCount > 0) {
            return ['url' => route('pm.schedules.index', ['status' => 'overdue']), 'label' => 'Lihat Jadwal PM Terlambat'];
        }

        return ['url' => route('pm.schedules.index'), 'label' => 'Buka Jadwal PM (4 Minggu)'];
    }

    private function emptyResponse(): array
    {
        return [
            'eligible' => false,
            'has_notifications' => false,
            'is_urgent' => false,
            'badge_count' => 0,
            'fingerprint' => '',
            'title' => 'Tidak ada pengingat PM',
            'body' => '',
            'items' => [],
            'schedule_summary' => [
                'enabled' => false,
                'lead_days' => 7,
                'current_week' => PmSchedule::weekOfMonth(now()),
                'current_week_label' => '',
                'overdue_count' => 0,
                'due_today_count' => 0,
                'upcoming_count' => 0,
                'this_week_count' => 0,
                'total_alerts' => 0,
            ],
            'approval_summary' => [
                'enabled' => false,
                'waiting_examination' => 0,
                'waiting_approval' => 0,
                'total' => 0,
            ],
            'urls' => [
                'schedules' => route('pm.schedules.index'),
                'scan' => route('pm.scan'),
                'reports' => route('pm.index'),
                'target' => route('pm.index'),
                'primary_label' => 'Buka PM',
            ],
            'config' => [
                'repeat_minutes' => 60,
                'sound_enabled' => true,
                'lead_days' => 7,
            ],
        ];
    }
}
