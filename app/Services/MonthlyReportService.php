<?php

namespace App\Services;

use App\Models\Checklist;
use App\Models\Inspection;
use App\Models\Machine;
use Illuminate\Support\Carbon;

class MonthlyReportService
{
    public const MONTHS_ID = [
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

    public function build(Machine $machine, int $year, int $month): array
    {
        $machine->loadMissing(['location', 'schedules.checklist']);

        $start = Carbon::create($year, $month, 1)->startOfDay();
        $end = $start->copy()->endOfMonth()->endOfDay();
        $daysInMonth = $start->daysInMonth;

        $inspections = Inspection::with(['creator', 'submitter', 'verifier', 'location', 'ownerLocation'])
            ->where('machine_id', $machine->id)
            ->where('period', 'daily')
            ->whereBetween('inspection_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('inspection_date')
            ->get();

        $inspectionsByDay = [];
        foreach ($inspections as $inspection) {
            $day = (int) $inspection->inspection_date->day;
            $inspectionsByDay[$day] = $inspection;
        }

        // Determine base checklist definition (active daily schedule > form_name > latest inspection snapshot)
        $dailySchedule = $machine->schedules
            ->where('period', 'daily')
            ->sortByDesc('active')
            ->first();

        $checklist = $dailySchedule?->checklist;
        if (! $checklist && ! empty($machine->form_name)) {
            $checklist = Checklist::where('name', $machine->form_name)->first();
        }

        $latestInspection = $inspections->last();
        $baseItems = $checklist
            ? ($checklist->items ?? [])
            : ($latestInspection?->snapshot['items'] ?? []);

        $documentCode = $checklist
            ? $checklist->effectiveDocumentCode()
            : ($latestInspection?->snapshot['document_code'] ?? ChecklistSchema::DEFAULT_DOCUMENT_CODE);

        $templateName = $checklist?->name
            ?? ($latestInspection?->snapshot['name'] ?? ($machine->form_name ?: 'Belum ada template'));

        $structured = ChecklistSchema::structured($baseItems);
        $flatRows = ChecklistSchema::flatten($baseItems);

        // Pre-index each day's answers for fast matching
        $standbyDays = app(MachineStandbyService::class)->standbyMapForMonth($machine, $year, $month);
        $dayAnswers = [];
        $dayInitials = [];
        $daysChecked = 0;
        $daysVerified = 0;
        $daysStandby = 0;
        $okCount = 0;
        $ngCount = 0;
        $naCount = 0;

        for ($d = 1; $d <= $daysInMonth; $d++) {
            $insp = $inspectionsByDay[$d] ?? null;
            if (! $insp) {
                if (isset($standbyDays[$d])) {
                    $dayInitials[$d] = 'SB';
                    $daysStandby++;
                } else {
                    $dayInitials[$d] = '';
                }

                continue;
            }

            $isSubmitted = $insp->status !== 'draft';
            if ($isSubmitted) {
                $daysChecked++;
                if ($insp->status === 'verified') {
                    $daysVerified++;
                }
                $actorName = $insp->submitter?->name ?? $insp->creator?->name ?? '';
                $dayInitials[$d] = self::makeInitials($actorName);
            } elseif (isset($standbyDays[$d])) {
                $dayInitials[$d] = 'SB';
                $daysStandby++;
            } else {
                $dayInitials[$d] = '';
            }

            $snapFlat = ChecklistSchema::flatten($insp->snapshot['items'] ?? []);
            $answers = $insp->answers ?? [];

            $byKey = [];
            $bySignature = [];
            $byIndex = [];

            foreach ($snapFlat as $sRow) {
                $idx = $sRow['index'];
                $ans = $answers[$idx] ?? null;
                if (! is_array($ans)) {
                    continue;
                }
                $record = [
                    'value' => $ans['value'] ?? null,
                    'note' => trim((string) ($ans['note'] ?? '')),
                    'type' => $sRow['type'] ?? 'condition',
                    'unit' => $sRow['unit'] ?? '',
                    'status' => $insp->status,
                    'inspection_id' => $insp->id,
                ];
                $answerKey = $ans['key'] ?? $sRow['key'];
                if ($answerKey) {
                    $byKey[$answerKey] = $record;
                }
                $sig = mb_strtolower(trim(($sRow['title'] ?? '').'|'.($sRow['standard'] ?? '')));
                $bySignature[$sig] = $record;
                $byIndex[$idx] = $record;
            }

            $dayAnswers[$d] = [
                'inspection' => $insp,
                'is_submitted' => $isSubmitted,
                'by_key' => $byKey,
                'by_signature' => $bySignature,
                'by_index' => $byIndex,
            ];
        }

        // Build matrix cells keyed by flat index
        $matrix = [];
        $rowNotes = [];

        foreach ($flatRows as $row) {
            $flatIdx = $row['index'];
            $sig = mb_strtolower(trim(($row['title'] ?? '').'|'.($row['standard'] ?? '')));
            $matrix[$flatIdx] = [];
            $notes = [];

            for ($d = 1; $d <= $daysInMonth; $d++) {
                $dayData = $dayAnswers[$d] ?? null;
                if (! $dayData || ! $dayData['is_submitted']) {
                    if (isset($standbyDays[$d])) {
                        $matrix[$flatIdx][$d] = [
                            'value' => 'SB',
                            'symbol' => 'SB',
                            'note' => $standbyDays[$d]['reason'] ?? 'Standby',
                            'inspection_id' => null,
                            'is_draft' => false,
                            'is_standby' => true,
                        ];
                    } else {
                        $matrix[$flatIdx][$d] = [
                            'value' => null,
                            'symbol' => '',
                            'note' => '',
                            'inspection_id' => $dayData['inspection']->id ?? null,
                            'is_draft' => $dayData !== null && ! $dayData['is_submitted'],
                            'is_standby' => false,
                        ];
                    }

                    continue;
                }

                $found = $dayData['by_key'][$row['key']]
                    ?? $dayData['by_signature'][$sig]
                    ?? $dayData['by_index'][$flatIdx]
                    ?? null;

                $val = $found['value'] ?? null;
                $type = $found['type'] ?? $row['type'];
                $unit = $found['unit'] ?? $row['unit'];
                $symbol = ChecklistSchema::formatSymbol($val !== null ? (string) $val : null, $type, $unit);
                $note = $found['note'] ?? '';

                if ($val === 'OK') {
                    $okCount++;
                } elseif ($val === 'NG') {
                    $ngCount++;
                } elseif ($val === 'NA') {
                    $naCount++;
                }

                if ($note !== '') {
                    $notes[] = sprintf('%02d/%02d: %s', $d, $month, $note);
                }

                $matrix[$flatIdx][$d] = [
                    'value' => $val,
                    'symbol' => $symbol,
                    'note' => $note,
                    'inspection_id' => $dayData['inspection']->id,
                    'is_draft' => false,
                ];
            }

            $rowNotes[$flatIdx] = $notes;
        }

        return [
            'machine' => $machine,
            'checklist' => $checklist,
            'template_name' => $templateName,
            'document_code' => $documentCode,
            'year' => $year,
            'month' => $month,
            'month_name' => self::MONTHS_ID[$month] ?? (string) $month,
            'days_in_month' => $daysInMonth,
            'structured' => $structured,
            'matrix' => $matrix,
            'row_notes' => $rowNotes,
            'day_initials' => $dayInitials,
            'inspections_by_day' => $inspectionsByDay,
            'standby_days' => $standbyDays,
            'standby_notes' => $this->buildStandbyNotes($standbyDays, $dayAnswers, $month),
            'has_standby' => $daysStandby > 0,
            'is_full_month_standby' => $this->isFullMonthStandby($year, $month, $daysInMonth, $daysChecked, $daysStandby),
            'has_na' => ChecklistSchema::hasAllowNa($baseItems) || $naCount > 0,
            'summary' => [
                'days_checked' => $daysChecked,
                'days_verified' => $daysVerified,
                'days_standby' => $daysStandby,
                'ok_count' => $okCount,
                'ng_count' => $ngCount,
                'na_count' => $naCount,
            ],
        ];
    }

    private function isFullMonthStandby(int $year, int $month, int $daysInMonth, int $daysChecked, int $daysStandby): bool
    {
        if ($daysChecked > 0 || $daysStandby <= 0) {
            return false;
        }

        $today = today();
        if ($year > $today->year || ($year === $today->year && $month > $today->month)) {
            return false;
        }

        $elapsedDays = ($year === $today->year && $month === $today->month)
            ? min($daysInMonth, (int) $today->day)
            : $daysInMonth;

        return $elapsedDays > 0 && $daysStandby >= $elapsedDays;
    }

    private function buildStandbyNotes(array $standbyDays, array $dayAnswers, int $month): array
    {
        $ranges = [];
        $current = null;

        foreach ($standbyDays as $day => $info) {
            if (($dayAnswers[$day]['is_submitted'] ?? false) === true) {
                continue;
            }
            $reason = trim((string) ($info['reason'] ?? 'Standby'));
            if ($current && $current['reason'] === $reason && $current['end'] === $day - 1) {
                $current['end'] = $day;
            } else {
                if ($current) {
                    $ranges[] = $current;
                }
                $current = ['start' => $day, 'end' => $day, 'reason' => $reason];
            }
        }
        if ($current) {
            $ranges[] = $current;
        }

        return array_map(function ($r) use ($month) {
            $dateText = $r['start'] === $r['end']
                ? sprintf('%02d/%02d', $r['start'], $month)
                : sprintf('%02d/%02d s/d %02d/%02d', $r['start'], $month, $r['end'], $month);

            return "Standby {$dateText}: {$r['reason']}";
        }, $ranges);
    }

    public static function makeInitials(string $name): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $name));
        if ($clean === '') {
            return '';
        }
        $parts = explode(' ', $clean);
        if (count($parts) === 1) {
            return mb_strtoupper(mb_substr($parts[0], 0, 2));
        }
        $initials = '';
        foreach (array_slice($parts, 0, 3) as $part) {
            $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        }

        return $initials;
    }
}
