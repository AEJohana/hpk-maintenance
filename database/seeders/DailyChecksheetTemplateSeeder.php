<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Checklist;
use App\Models\Machine;
use App\Models\MaintenanceSchedule;
use App\Services\ChecklistSchema;
use Illuminate\Database\Seeder;

class DailyChecksheetTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $definitions = self::definitions();
        $applied = 0;
        $skipped = 0;

        foreach ($definitions as $def) {
            $machines = Machine::query()->where(function ($q) use ($def) {
                $q->whereIn('form_name', $def['match_form_names']);
                if (! empty($def['match_machine_names'])) {
                    $q->orWhereIn('name', $def['match_machine_names']);
                }
                if (! empty($def['match_codes'])) {
                    $q->orWhereIn('code', $def['match_codes']);
                }
            })->get();

            if ($machines->isEmpty()) {
                $skipped++;
                $this->command?->line("Lewati template [{$def['name']}] — tidak ada mesin yang cocok di master mesin.");

                continue;
            }

            $branchIds = $machines->pluck('branch_id')->filter()->unique()->values();
            if ($branchIds->isEmpty()) {
                $branchIds = collect([Branch::firstOrFail()->id]);
            }

            foreach ($branchIds as $branchId) {
                $branchMachines = $machines->where('branch_id', $branchId);
                $existingFormNames = $branchMachines->pluck('form_name')->filter()->unique()->values();

                // Reuse existing checklist name in master if already linked on those machines
                $checklist = Checklist::where('branch_id', $branchId)
                    ->whereIn('name', array_merge($existingFormNames->all(), $def['match_form_names'], [$def['name']]))
                    ->first();

                $payload = [
                    'document_code' => $def['document_code'],
                    'description' => $def['description'],
                    'items' => ChecklistSchema::normalize($def['items']),
                    'active' => true,
                ];

                if ($checklist) {
                    $checklist->update($payload);
                } else {
                    $targetName = $existingFormNames->first() ?: $def['name'];
                    $checklist = Checklist::create(array_merge($payload, [
                        'branch_id' => $branchId,
                        'name' => $targetName,
                    ]));
                }

                // Ensure matching machines are linked and have daily schedule synchronized
                foreach ($branchMachines as $machine) {
                    if (empty($machine->form_name)) {
                        $machine->update(['form_name' => $checklist->name]);
                    }
                    MaintenanceSchedule::updateOrCreate(
                        ['machine_id' => $machine->id, 'period' => 'daily'],
                        [
                            'checklist_id' => $checklist->id,
                            'starts_on' => today(),
                            'weekdays' => [1, 2, 3, 4, 5, 6, 7],
                            'active' => $machine->active,
                        ]
                    );
                }

                $applied++;
                $this->command?->info("Berhasil menerapkan template [{$checklist->name}] ke {$branchMachines->count()} mesin.");
            }
        }

        $this->command?->info("Selesai: {$applied} template diterapkan, {$skipped} template dilewati.");
    }

    public static function definitions(): array
    {
        return [
            [
                'name' => 'PRD Maintenance - GMAW',
                'match_form_names' => ['PRD Maintenance - GMAW'],
                'match_machine_names' => ['GMAW'],
                'match_codes' => [],
                'document_code' => 'MTC-Fo-001, Ver 1.3 / 14-01-2014 (1/1)',
                'description' => 'Daftar Pemeriksaan Harian Mesin Las GMAW (referensi doc_laporan/laporan harian.pdf).',
                'items' => [
                    self::single('gas_argon_mix', 'Gas Argon Mix', 'Tidak ada suara asing pada selang'),
                    self::single('regulator_argon_mix', 'Regulator Argon Mix', 'Berfungsi dengan baik'),
                    self::single('contact_tip', 'Contact tip', 'Kondisi baik tanpa cacat'),
                    self::single('orifice_keramik', 'Orifice (Keramik)', 'Tidak tersumbat'),
                    self::single('nozzle', 'Nozzle', 'Tanpa kerak'),
                    self::single('wire_feeder', 'Wire Feeder / Roll feeder', 'Feeder berputar dengan baik'),
                    self::single('power_switch', 'Power switch', 'Saat di aktifkan ke arah on lampu indikator mesin menyala'),
                    self::group('tampilan_hasil_las', 'Tampilan dari hasil las', [
                        'Tanpa defect',
                        'Tanpa deviasi',
                    ]),
                    self::single('cooling_fan', 'Cooling fan (Ada / NA)', 'Suara putaran kipas halus', true),
                    self::single('indikator_ampere_meter', 'Pengecekan indikator Ampere meter', '180A - 210A'),
                    self::single('indikator_volt_meter', 'Pengecekan indikator Volt meter', 'Berfungsi dengan baik'),
                    self::single('tombol_inching', 'Tombol Inching', 'Berfungsi dengan baik'),
                    self::single('switch_stang_las', 'Switch stang las', 'Berfungsi dengan baik'),
                    self::single('baut_kelengkapan_mesin', 'Baut Kelengkapan Mesin', 'Terpasang lengkap'),
                    ChecklistSchema::standardCleanlinessBlock(),
                ],
            ],
            [
                'name' => 'PRD Maintenance - Las CO2 Rotary',
                'match_form_names' => ['PRD Maintenance - Las CO2 Rotary'],
                'match_machine_names' => ['Las CO2 Rotary'],
                'match_codes' => ['F-15-04'],
                'document_code' => 'MTC-Fo-001, Ver 1.3 / 14-01-2014 (1/1)',
                'description' => 'Daftar Pemeriksaan Harian Mesin Las CO2 Rotary (referensi doc_laporan/Laporan Harian CO2 Rotary.pdf).',
                'items' => [
                    self::single('gas_co2', 'Gas', 'Tidak ada suara asing pada selang'),
                    self::single('pressure_gauge_co2', 'Pressure Gauge (valve CO2)', 'Berfungsi dengan baik'),
                    self::single('contact_tip', 'Contact tip', 'Kondisi baik tanpa cacat'),
                    self::single('orifice', 'Orifice', 'Tidak tersumbat'),
                    self::single('nozzle', 'Nozzle', 'Tanpa kerak'),
                    self::single('wire_feeder', 'Wire Feeder / Roll feeder', 'Feeder berputar dengan baik'),
                    self::single('power_switch', 'Power switch', 'Saat di aktifkan ke arah on mesin menyala'),
                    self::group('tampilan_hasil_las', 'Tampilan dari hasil las', [
                        'Tanpa defect',
                        'Tanpa deviasi',
                    ]),
                    self::single('cooling_fan', 'Cooling fan', 'Suara putaran kipas halus'),
                    self::single('setting_arus', 'Pencatatan setting arus', '180A - 210A'),
                    self::single('setting_tegangan', 'Pencatatan setting tegangan', '18V - 20V'),
                    self::single('tombol_inching', 'Tombol Inching', 'Berfungsi dengan baik'),
                    self::single('baut_kelengkapan_mesin', 'Baut Kelengkapan Mesin', 'Terpasang Lengkap'),
                    ChecklistSchema::standardCleanlinessBlock(),
                ],
            ],
            [
                'name' => 'PRD Maintenance - SMAW/Gouging/Submerged',
                'match_form_names' => ['PRD Maintenance - SMAW/Gouging/Submerged'],
                'match_machine_names' => ['SMAW', 'SMAW WELDING PORTABLE'],
                'match_codes' => [],
                'document_code' => 'MTC-Fo-001, Ver 1.3 / 14-01-2014 (1/1)',
                'description' => 'Daftar Pemeriksaan Harian Mesin SMAW Welding Portable (referensi doc_laporan/Laporan Harian SMAW.pdf).',
                'items' => [
                    self::single('stang_las', 'Stang Las', 'Kondisi baik'),
                    self::single('kabel_power', 'Kabel power', 'Berfungsi dengan baik'),
                    self::single('kabel_masa', 'Kabel masa', 'Kondisi baik'),
                    self::single('potensio_knop_amper', 'Potensio knop amper', 'Berfungsi dengan baik'),
                    self::single('power_switch', 'Power Switch', 'Saat diaktifkan ke arah ON mesin menyala'),
                    ChecklistSchema::standardCleanlinessBlock(),
                ],
            ],
            [
                'name' => 'PRD Maintenance - Swing Crane',
                'match_form_names' => ['PRD Maintenance - Swing Crane'],
                'match_machine_names' => ['Swing Crane', 'Swing Crane 500kg'],
                'match_codes' => [],
                'document_code' => 'MTC-Fo-001, Ver 1.3 / 14-04-2014 (1/1)',
                'description' => 'Daftar Pemeriksaan Harian Swing Crane (referensi doc_laporan/Laporan Harian Swing Crane.pdf).',
                'items' => [
                    self::single('simbol_k3_crane', 'Terdapat Simbol K3 di Crane', 'Bersih dari debu dan dapat terbaca'),
                    self::single('safety_coil', 'Kondisi Safety Coil', 'Berfungsi dengan baik'),
                    self::single('rantai_atau_sling', 'Rantai atau Sling Dalam Keadaan Baik', 'Tidak berkarat, tidak putus, tidak aus'),
                    self::single('hook', 'Hook', 'Tidak retak, tidak cacat, tidak rusak'),
                    self::single('tali_pengaman', 'Kondisi Tali Pengaman', 'Baik dan tidak putus'),
                    self::single('tombol_kontrol', 'Kondisi Tombol Kontrol', 'Bersih dan berfungsi'),
                    self::single('kabel_tombol_kontrol', 'Kabel Tombol Kontrol', 'Baik tidak putus / terkelupas'),
                    self::single('gerakan_hoist', 'Gerakan hoist', 'Bergerak dengan halus'),
                    self::single('suara_crane', 'Suara', 'Tidak ada suara kasar / tidak normal dari crane'),
                    self::group('kebersihan_mesin_dan_area', 'Kebersihan Mesin dan Area sekitarnya', [
                        'Bersih dari sarang laba-laba',
                    ]),
                ],
            ],
            [
                'name' => 'PRD Maintenance - Robot Welding',
                'match_form_names' => ['PRD Maintenance - Robot Welding'],
                'match_machine_names' => ['Robot Welding', 'Robot Welding JAL'],
                'match_codes' => [],
                'document_code' => 'MTC-Fo-001, Ver 1.3 / 14-01-2014 (1/1)',
                'description' => 'Daftar Pemeriksaan Harian Robot Welding (referensi doc_laporan/Laporan Harian Welding Robot.pdf).',
                'items' => [
                    self::single('power_switch', 'Power switch', 'Saat diaktifkan ke arah on mesin menyala'),
                    self::single('kipas_blower_sirkulasi', 'Kipas / Blower sirkulasi', 'Dibersihkan dari kotoran dan debu'),
                    self::single('servo_motor_axis', 'Servo motor 1,2,3,4,5,6 Axis', 'Suara Halus dan bersih dari debu'),
                    self::single('home_position_axis', 'Home Position 3 Axis (1,2,3,4,5,6)', 'Saat mesin berada di Home position, posisi Plate indicator zero harus sejajar'),
                    self::single('solenoid_valve_co2', 'Solenoid valve CO2', 'Berfungsi dengan baik (Jika gas CO2 keluar dari Nozzle)'),
                    self::single('gas_co2', 'Gas CO2', 'Tidak ada suara asing pada selang'),
                    self::single('contact_tip', 'Contact tip', 'Kondisi baik tanpa cacat'),
                    self::single('nozzle', 'Nozzle', 'Tanpa kerak'),
                    self::single('wire_feeder', 'Wire Feeder / Roll feeder', 'Feeder berputar dengan baik'),
                    self::single('pressure_gauge_regulator', 'Pressure Gauge Regulator', 'Berfungsi dengan baik'),
                    self::single('baut_kelengkapan_mesin', 'Baut Kelengkapan Mesin', 'Terpasang Lengkap'),
                    ChecklistSchema::standardCleanlinessBlock(),
                    self::single('jig_clamp', 'Jig Clamp', 'Berfungsi dengan baik'),
                ],
            ],
            [
                'name' => 'PRD Maintenance - Irregular Dished Head Folding Machine',
                'match_form_names' => ['PRD Maintenance - Irregular Dished Head Folding Machine', 'PRD Maintenance - SHUIPO1'],
                'match_machine_names' => ['Irregular Dished Head Folding Machine', 'SHUIPO1'],
                'match_codes' => ['I-21-02', 'I - 21 - 02'],
                'document_code' => 'MTC-Fo-001, Ver 1.3 / 14-04-2014 (1/1)',
                'description' => 'Daftar Pemeriksaan Harian Irregular Dished Head Folding Machine (referensi doc_laporan/Laporan Harian SHUIPO1.pdf).',
                'items' => [
                    self::single('bantalan_roller', 'Bantalan Roller', 'Tidak mengalami keausan'),
                    self::single('pressure_angin', 'Pressure Angin', 'Tekanan angin sebesar 4 s/d 6 Bar pada regulator'),
                    self::single('sambungan_angin', 'Sambungan angin', 'Tidak bocor'),
                    self::single('cooling_fan', 'Cooling fan (Ada / NA)', 'Suara putaran kipas halus', true),
                    ChecklistSchema::standardCleanlinessBlock(),
                ],
            ],
        ];
    }

    private static function single(string $key, string $title, string $standard = '', bool $allowNa = false): array
    {
        return [
            'key' => $key,
            'is_group' => false,
            'title' => $title,
            'label' => $title,
            'standard' => $standard,
            'type' => 'condition',
            'allow_na' => $allowNa,
            'unit' => '',
            'photo_rule' => 'optional',
        ];
    }

    private static function group(string $key, string $title, array $subTitles): array
    {
        $children = [];
        foreach ($subTitles as $idx => $subTitle) {
            $children[] = [
                'key' => $key.'_'.($idx + 1),
                'title' => $subTitle,
                'label' => $subTitle,
                'standard' => '',
                'type' => 'condition',
                'allow_na' => false,
                'unit' => '',
                'photo_rule' => 'optional',
            ];
        }

        return [
            'key' => $key,
            'is_group' => true,
            'title' => $title,
            'label' => $title,
            'children' => $children,
        ];
    }
}
