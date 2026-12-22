<?php

namespace App\Services;

use App\Models\RepairRequest;
use Carbon\CarbonInterface;

class PpmNumberGenerator
{
    private const ROMAN_MONTHS = [
        1 => 'I',
        2 => 'II',
        3 => 'III',
        4 => 'IV',
        5 => 'V',
        6 => 'VI',
        7 => 'VII',
        8 => 'VIII',
        9 => 'IX',
        10 => 'X',
        11 => 'XI',
        12 => 'XII',
    ];

    /**
     * Generate NO. P/P secara aman di dalam transaksi DB (harus dipanggil dalam DB::transaction).
     *
     * @return array{pp_number: string, pp_sequence: int, pp_year: int, pp_month: int}
     */
    public function generate(?CarbonInterface $at = null): array
    {
        $date = $at ?? now();
        $year = (int) $date->format('Y');
        $month = (int) $date->format('n');
        $resetPeriod = config('ppm.reset_period', 'monthly');

        $query = RepairRequest::query()
            ->whereNotNull('pp_sequence')
            ->where('pp_year', $year);

        if ($resetPeriod === 'monthly') {
            $query->where('pp_month', $month);
        }

        $latest = $query->orderByDesc('pp_sequence')->lockForUpdate()->first();
        $nextSequence = ($latest?->pp_sequence ?? 0) + 1;

        $number = $this->formatNumber($nextSequence, $date);

        // Pastikan benar-benar unik apabila format berubah atau ada data manual
        while (RepairRequest::where('pp_number', $number)->lockForUpdate()->exists()) {
            $nextSequence++;
            $number = $this->formatNumber($nextSequence, $date);
        }

        return [
            'pp_number' => $number,
            'pp_sequence' => $nextSequence,
            'pp_year' => $year,
            'pp_month' => $month,
        ];
    }

    public function formatNumber(int $sequence, CarbonInterface $date): string
    {
        $format = (string) config('ppm.number_format', '{seq:3}/PP/{roman_month}/{year}');
        $monthNum = (int) $date->format('n');

        $result = preg_replace_callback('/\{seq(?::(\d+))?\}/', function (array $matches) use ($sequence): string {
            $pad = isset($matches[1]) ? (int) $matches[1] : 3;

            return str_pad((string) $sequence, max(1, $pad), '0', STR_PAD_LEFT);
        }, $format);

        return strtr($result, [
            '{month}' => $date->format('m'),
            '{roman_month}' => self::ROMAN_MONTHS[$monthNum] ?? (string) $monthNum,
            '{year}' => $date->format('Y'),
            '{short_year}' => $date->format('y'),
        ]);
    }
}
