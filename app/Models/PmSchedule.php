<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class PmSchedule extends Model
{
    public const STATUS_OVERDUE = 'overdue';
    public const STATUS_DUE_TODAY = 'due_today';
    public const STATUS_UPCOMING = 'upcoming';
    public const STATUS_SCHEDULED = 'scheduled';

    protected $table = 'trnks_pm_schedules';

    protected $guarded = ['id'];

    protected $casts = [
        'branch_id' => 'integer',
        'machine_id' => 'integer',
        'pm_form_id' => 'integer',
        'last_report_id' => 'integer',
        'next_due_date' => 'date',
        'previous_due_date' => 'date',
        'last_completed_date' => 'date',
        'active' => 'boolean',
    ];

    /**
     * Memetakan tanggal ke kelompok 4 minggu dalam 1 bulan:
     * - Minggu 1: Tgl 1 - 7
     * - Minggu 2: Tgl 8 - 14
     * - Minggu 3: Tgl 15 - 21
     * - Minggu 4: Tgl 22 - akhir bulan (28/29/30/31)
     */
    public static function weekOfMonth(Carbon $date): int
    {
        $day = $date->day;
        if ($day <= 7) {
            return 1;
        }
        if ($day <= 14) {
            return 2;
        }
        if ($day <= 21) {
            return 3;
        }

        return 4;
    }

    /**
     * Mengembalikan rentang tanggal akurat untuk Minggu 1..4 pada bulan & tahun tertentu.
     *
     * @return array{week: int, start: Carbon, end: Carbon, start_day: int, end_day: int, label: string}
     */
    public static function weekDateRange(int $year, int $month, int $week): array
    {
        $week = max(1, min(4, $week));
        $monthStart = Carbon::create($year, $month, 1)->startOfDay();
        $daysInMonth = $monthStart->daysInMonth;

        $startDay = match ($week) {
            1 => 1,
            2 => 8,
            3 => 15,
            default => 22,
        };
        $endDay = match ($week) {
            1 => min(7, $daysInMonth),
            2 => min(14, $daysInMonth),
            3 => min(21, $daysInMonth),
            default => $daysInMonth,
        };

        $start = Carbon::create($year, $month, $startDay)->startOfDay();
        $end = Carbon::create($year, $month, $endDay)->endOfDay();

        return [
            'week' => $week,
            'start' => $start,
            'end' => $end,
            'start_day' => $startDay,
            'end_day' => $endDay,
            'label' => "Minggu {$week} (Tgl {$startDay}–{$endDay})",
        ];
    }

    /**
     * Menggeser tanggal berdasarkan periode PM tanpa overflow akhir bulan
     * (contoh: 31 Jan + 1 Bulan -> 28 Feb, bukan 3 Mar).
     */
    public static function addPeriodToDate(Carbon $baseDate, string $period): Carbon
    {
        $base = $baseDate->copy()->startOfDay();

        return match ($period) {
            '1_bulan' => $base->addMonthsNoOverflow(1),
            '3_bulan' => $base->addMonthsNoOverflow(3),
            '6_bulan' => $base->addMonthsNoOverflow(6),
            '1_tahun' => $base->addYearsNoOverflow(1),
            default => $base->addMonthsNoOverflow(3),
        };
    }

    public static function periodMonths(string $period): int
    {
        return match ($period) {
            '1_bulan' => 1,
            '3_bulan' => 3,
            '6_bulan' => 6,
            '1_tahun' => 12,
            default => 3,
        };
    }

    public static function statusLabels(): array
    {
        return [
            self::STATUS_OVERDUE => 'Terlambat',
            self::STATUS_DUE_TODAY => 'Jatuh Tempo Hari Ini',
            self::STATUS_UPCOMING => 'Akan Datang',
            self::STATUS_SCHEDULED => 'Terjadwal',
        ];
    }

    public function periodLabel(): string
    {
        return config('pm.periods')[$this->period] ?? $this->period;
    }

    public function weekNumber(): int
    {
        return $this->next_due_date ? self::weekOfMonth($this->next_due_date) : 1;
    }

    public function statusFor(?Carbon $today = null, int $leadDays = 7): string
    {
        $today = ($today ? $today->copy() : today())->startOfDay();
        $due = $this->next_due_date?->copy()->startOfDay();
        if (! $due) {
            return self::STATUS_SCHEDULED;
        }

        if ($due->lt($today)) {
            return self::STATUS_OVERDUE;
        }
        if ($due->equalTo($today)) {
            return self::STATUS_DUE_TODAY;
        }
        if ($due->lte($today->copy()->addDays(max(0, $leadDays)))) {
            return self::STATUS_UPCOMING;
        }

        return self::STATUS_SCHEDULED;
    }

    public function daysUntilDue(?Carbon $today = null): int
    {
        $today = ($today ? $today->copy() : today())->startOfDay();
        $due = $this->next_due_date?->copy()->startOfDay();
        if (! $due) {
            return 0;
        }

        return (int) $today->diffInDays($due, false);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function machine()
    {
        return $this->belongsTo(Machine::class);
    }

    public function pmForm()
    {
        return $this->belongsTo(PmForm::class, 'pm_form_id');
    }

    public function lastReport()
    {
        return $this->belongsTo(PmReport::class, 'last_report_id');
    }
}
