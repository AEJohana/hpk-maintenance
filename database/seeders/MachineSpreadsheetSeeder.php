<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Checklist;
use App\Models\Department;
use App\Models\Location;
use App\Models\Machine;
use App\Models\MachineStandby;
use DateTime;
use Illuminate\Database\Seeder;

class MachineSpreadsheetSeeder extends Seeder
{
    public function run(): void
    {
        $csvPath = database_path('data/machines.csv');
        if (! file_exists($csvPath)) {
            $this->command?->warn("CSV file not found at: {$csvPath}");

            return;
        }

        $branch = Branch::firstOrCreate(['name' => 'Cabang Utama']);
        $department = Department::firstOrCreate(['name' => 'Produksi'], ['branch_id' => $branch->id]);

        $file = fopen($csvPath, 'r');
        fgetcsv($file); // Skip empty line 1
        $header = fgetcsv($file); // Header line 2

        $usedCodes = [];
        $rowNum = 0;
        $insertedCount = 0;

        while (($row = fgetcsv($file)) !== false) {
            if (empty(array_filter($row))) {
                continue;
            }

            $rowNo = trim($row[1] ?? '');
            $namaMesin = trim($row[2] ?? '');
            $rawCode = trim($row[5] ?? '');
            if ($namaMesin === '' || $this->isDummyRow($rowNo, $namaMesin, $rawCode)) {
                continue;
            }

            $rowNum++;

            // Clean machine code
            if ($rawCode === '') {
                $rawCode = $namaMesin.'-'.$rowNum;
            }

            $finalCode = $rawCode;
            if (isset($usedCodes[$finalCode])) {
                $finalCode = $namaMesin.'-'.$rawCode;
            }
            if (isset($usedCodes[$finalCode])) {
                $finalCode = $finalCode.'-'.$rowNum;
            }
            $usedCodes[$finalCode] = true;

            // Handle location (normalized to avoid case/spacing duplicates)
            $locName = $this->normalizeLocationName($row[16] ?? '');
            $locationId = null;
            if ($locName !== '' && ! in_array(strtolower($locName), ['-', 'n/a'], true)) {
                $location = Location::firstOrCreate(
                    ['name' => $locName, 'branch_id' => $branch->id],
                    ['area' => 'Area Pabrik']
                );
                $locationId = $location->id;
            } else {
                $defaultLoc = Location::firstOrCreate(
                    ['name' => 'Workshop Utama', 'branch_id' => $branch->id],
                    ['area' => 'Area Pabrik']
                );
                $locationId = $defaultLoc->id;
            }

            // Handle checklist form (normalized spacing & prefix capitalization)
            $formName = $this->normalizeFormName($row[3] ?? '');
            if ($formName !== '') {
                Checklist::firstOrCreate(
                    ['name' => $formName, 'branch_id' => $branch->id],
                    ['items' => [
                        ['label' => 'Kondisi Fisik & Kebersihan', 'type' => 'condition', 'unit' => ''],
                        ['label' => 'Fungsi Operasional & Kelistrikan', 'type' => 'condition', 'unit' => ''],
                    ]]
                );
            }

            // Technical specifications
            $brand = $this->nullify($row[6] ?? null);
            $machineType = $this->nullify($row[7] ?? null);
            $model = $this->nullify($row[8] ?? null);
            $serialNumber = $this->nullify($row[9] ?? null);
            $assetNumber = $this->nullify($row[10] ?? null);
            $assetDesc = $this->nullify($row[11] ?? null);
            $originCountry = $this->nullify($row[12] ?? null);
            $year = $this->parseYear($row[13] ?? null);
            $receivedDate = $this->parseDate($row[14] ?? null);
            $operationalDate = $this->parseDate($row[15] ?? null);
            $condition = $this->nullify($row[17] ?? null) ?? 'Baik';
            $kw = $this->parseDecimal($row[18] ?? null);
            $hp = $this->parseDecimal($row[19] ?? null);
            $capacity = $this->nullify($row[20] ?? null);
            $status = $this->nullify($row[21] ?? null) ?? 'Beroperasi';
            $percentage = $this->parsePercentage($row[22] ?? null);
            $quantity = ! empty($row[23]) && is_numeric($row[23]) ? (int) $row[23] : 1;
            $poNumber = $this->nullify($row[24] ?? null);
            $imageUrl = $this->parseImageUrl($row[4] ?? null);

            // Format QR Code: "[Nama mesin] / [Nomor Mesin] / [Nama Form Pemeriksaan]"
            $qrValue = Machine::formatQrValue($namaMesin, $finalCode, $formName);

            $machine = Machine::updateOrCreate(
                ['code' => $finalCode],
                [
                    'name' => $namaMesin,
                    'qr_value' => $qrValue,
                    'department_id' => $department->id,
                    'location_id' => $locationId,
                    'branch_id' => $branch->id,
                    'active' => ! in_array(strtolower($status), ['rusak', 'nonaktif'], true),
                    'brand' => $brand,
                    'machine_type' => $machineType,
                    'model' => $model,
                    'serial_number' => $serialNumber,
                    'asset_number' => $assetNumber,
                    'asset_description' => $assetDesc,
                    'origin_country' => $originCountry,
                    'manufacture_year' => $year,
                    'received_date' => $receivedDate,
                    'operational_date' => $operationalDate,
                    'condition' => $condition,
                    'power_kw' => $kw,
                    'power_hp' => $hp,
                    'capacity' => $capacity,
                    'machine_status' => $status,
                    'condition_percentage' => $percentage,
                    'quantity' => $quantity,
                    'po_number' => $poNumber,
                    'image_url' => $imageUrl,
                    'form_name' => $formName ?: null,
                ]
            );

            if ($formName !== '') {
                $checklist = Checklist::where('name', $formName)->first();
                if ($checklist) {
                    \App\Models\MaintenanceSchedule::updateOrCreate(
                        ['machine_id' => $machine->id, 'period' => 'daily'],
                        [
                            'checklist_id' => $checklist->id,
                            'starts_on' => today(),
                            'weekdays' => [1, 2, 3, 4, 5, 6, 7],
                            'active' => $machine->active,
                        ]
                    );
                }
            }

            if (in_array(strtolower(trim($status)), ['stand by', 'standby'], true)) {
                $hasOngoing = MachineStandby::where('machine_id', $machine->id)->ongoing()->exists();
                if (! $hasOngoing) {
                    MachineStandby::create([
                        'branch_id' => $branch->id,
                        'machine_id' => $machine->id,
                        'started_on' => today()->toDateString(),
                        'ended_on' => null,
                        'reason' => 'Status awal Stand by dari master data mesin',
                        'verification_status' => MachineStandby::STATUS_VERIFIED,
                        'verified_at' => now(),
                        'verification_note' => 'Inisialisasi otomatis dari seeder spreadsheet.',
                    ]);
                }
            }

            $insertedCount++;
        }

        fclose($file);

        $this->command?->info("Berhasil mengimpor {$insertedCount} mesin dari spreadsheet.");
    }

    private const PLACEHOLDER_IMAGE_ID = '1ltIjM9KY6o8eHKbGOrLFaemq5YpaW4u4';

    private function isDummyRow(string $rowNo, string $namaMesin, string $rawCode): bool
    {
        if ($rowNo === '!!') {
            return true;
        }

        $lowerName = strtolower(trim($namaMesin));
        if (in_array($lowerName, ['example machine', 'uji coba', 'contoh tambah mesin'], true)) {
            return true;
        }

        $lowerCode = strtolower(trim($rawCode));
        if (in_array($lowerCode, ['123456', 'uji 1111', 'cnth-01'], true)) {
            return true;
        }

        return false;
    }

    private function normalizeLocationName(string $raw): string
    {
        $clean = trim((string) preg_replace('/\s+/', ' ', $raw));
        if ($clean === '') {
            return '';
        }

        $map = [
            'line1 subframe 1' => 'Line 1 Subframe 1',
            'line 2 wall assy sdt' => 'Line 2 Wall Assy SDT',
            'gas cutting' => 'Gas Cutting',
            'press shop' => 'Press Shop',
            'line 2 body 8 kosong' => 'Line 2 Body 8 KOSONG',
        ];

        $key = strtolower($clean);

        return $map[$key] ?? $clean;
    }

    private function normalizeFormName(string $raw): string
    {
        $clean = trim((string) preg_replace('/\s+/', ' ', $raw));
        if ($clean === '') {
            return '';
        }

        $clean = (string) preg_replace('/^prd\s+maintenance\s*-\s*/i', 'PRD Maintenance - ', $clean);
        $clean = (string) preg_replace('/^maintenance\s*-\s*/i', 'Maintenance - ', $clean);

        return trim($clean);
    }

    private function parseImageUrl(?string $val): ?string
    {
        $url = $this->nullify($val);
        if (! $url) {
            return null;
        }

        if (str_contains($url, self::PLACEHOLDER_IMAGE_ID)) {
            return null;
        }

        return $url;
    }

    private function nullify(?string $val): ?string
    {
        if ($val === null) {
            return null;
        }
        $val = trim($val);
        if (in_array(strtolower($val), ['', '-', 'n/a', 'na', 'data tidak tersedia', 'on proccess', 'belum produksi', 'null'], true)) {
            return null;
        }

        return $val;
    }

    private function parseYear(?string $val): ?int
    {
        if ($val === null) {
            return null;
        }
        if (preg_match('/\b(19\d\d|20\d\d)\b/', $val, $matches)) {
            return (int) $matches[1];
        }

        return null;
    }

    private function parseDate(?string $val): ?string
    {
        $val = $this->nullify($val);
        if (! $val) {
            return null;
        }

        $normalized = $this->translateIndonesianMonths($val);

        $formats = ['j/M/y', 'j/M/Y', 'j-M-y', 'j-M-Y', 'j M Y', 'j M y', 'Y-m-d', 'd/m/Y'];
        foreach ($formats as $fmt) {
            $d = DateTime::createFromFormat('!'.$fmt, $normalized);
            if ($d !== false) {
                return $d->format('Y-m-d');
            }
        }

        // Month-Year only formats (e.g., "Maret-17", "Des-2019", "Februari 2025")
        $monthYearFormats = ['M-y', 'M-Y', 'M Y', 'M y', 'M/Y', 'M/y'];
        foreach ($monthYearFormats as $fmt) {
            $d = DateTime::createFromFormat('!'.$fmt, $normalized);
            if ($d !== false) {
                return $d->format('Y-m-01');
            }
        }

        $ts = strtotime($normalized);
        if ($ts !== false && $ts > 0) {
            return date('Y-m-d', $ts);
        }

        return null;
    }

    private function translateIndonesianMonths(string $val): string
    {
        $replacements = [
            '/\bjanuari\b/i' => 'Jan',
            '/\bfebruari\b/i' => 'Feb',
            '/\bmaret\b/i' => 'Mar',
            '/\bapril\b/i' => 'Apr',
            '/\bmei\b/i' => 'May',
            '/\bjuni\b/i' => 'Jun',
            '/\bjuli\b/i' => 'Jul',
            '/\bagustus\b/i' => 'Aug',
            '/\bags\b/i' => 'Aug',
            '/\bagu\b/i' => 'Aug',
            '/\bseptember\b/i' => 'Sep',
            '/\boktober\b/i' => 'Oct',
            '/\bokt\b/i' => 'Oct',
            '/\bnovember\b/i' => 'Nov',
            '/\bdesember\b/i' => 'Dec',
            '/\bdes\b/i' => 'Dec',
        ];

        return (string) preg_replace(array_keys($replacements), array_values($replacements), trim($val));
    }

    private function parseDecimal(?string $val): ?float
    {
        $val = $this->nullify($val);
        if (! $val) {
            return null;
        }
        $clean = str_replace(',', '.', preg_replace('/[^0-9.,]/', '', $val));

        return is_numeric($clean) ? (float) $clean : null;
    }

    private function parsePercentage(?string $val): int
    {
        if (! $val) {
            return 100;
        }
        $num = preg_replace('/[^0-9]/', '', $val);

        return is_numeric($num) && $num !== '' ? min(100, max(0, (int) $num)) : 100;
    }
}
