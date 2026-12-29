<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PmGmawTemplateBuilder
{
    public const FORM_NAME = 'PRD Maintenance - GMAW';

    public const FORM_CODE = 'PM-GMAW';

    public const SOURCE_SHEET_NAME = 'Form Responses GMAW';

    public const PERIOD = '3_bulan';

    public const TEMPLATE_NAME = 'Lembar 3 Bulan GMAW';

    public const DOCUMENT_CODE = 'MTC-Fo-002 V1.3/19-03-12';

    public const DEFAULT_FILENAME = 'PM_GMAW_3_Bulan_MTC-Fo-002.xlsx';

    /**
     * Definisi master Form Preventive Maintenance GMAW berdasarkan
     * dokumen resmi perusahaan MTC-Fo-002 V1.3/19-03-12 (Lembar 3 Bulan GMAW)
     * serta opsi jawaban aktual di lapangan.
     *
     * @return array{
     *     name: string,
     *     code: string,
     *     source_sheet_name: string,
     *     description: string,
     *     supported_periods: array<int, string>,
     *     schema: array<int, array<string, mixed>>
     * }
     */
    public static function formDefinition(): array
    {
        return [
            'name' => self::FORM_NAME,
            'code' => self::FORM_CODE,
            'source_sheet_name' => self::SOURCE_SHEET_NAME,
            'description' => 'Daftar Pemeriksaan Berkala Mesin Las GMAW (Periode 3 Bulan · Dokumen MTC-Fo-002 V1.3/19-03-12).',
            'supported_periods' => [self::PERIOD],
            'schema' => [
                [
                    'key' => 'kabel_power_kondisi',
                    'section' => '1. Kabel Power',
                    'label' => '1a. Kondisi Kabel Power (tidak ada yang terkelupas & tidak putus)',
                    'excel_tag' => 'kabel_power_kondisi',
                    'type' => 'choice',
                    'options' => ['Baik', 'Terkelupas', 'Putus'],
                    'required' => true,
                    'period_scopes' => [self::PERIOD],
                    'photo_rule' => 'optional',
                ],
                [
                    'key' => 'kabel_power_clamping',
                    'section' => '1. Kabel Power',
                    'label' => '1b. Clamping Kabel Power (clamping harus kencang)',
                    'excel_tag' => 'kabel_power_clamping',
                    'type' => 'choice',
                    'options' => ['Kencang', 'Kendor'],
                    'required' => true,
                    'period_scopes' => [self::PERIOD],
                    'photo_rule' => 'optional',
                ],
                [
                    'key' => 'kabel_stang_las_kondisi',
                    'section' => '2. Kabel Stang Las',
                    'label' => '2a. Kondisi Kabel Stang Las (tidak ada yang terkelupas & tidak putus)',
                    'excel_tag' => 'kabel_stang_las_kondisi',
                    'type' => 'choice',
                    'options' => ['Baik', 'Terkelupas', 'Putus'],
                    'required' => true,
                    'period_scopes' => [self::PERIOD],
                    'photo_rule' => 'optional',
                ],
                [
                    'key' => 'kabel_stang_las_clamping',
                    'section' => '2. Kabel Stang Las',
                    'label' => '2b. Clamping Kabel Stang Las (clamping harus kencang)',
                    'excel_tag' => 'kabel_stang_las_clamping',
                    'type' => 'choice',
                    'options' => ['Kencang', 'Kendor'],
                    'required' => true,
                    'period_scopes' => [self::PERIOD],
                    'photo_rule' => 'optional',
                ],
                [
                    'key' => 'kabel_masa_kondisi',
                    'section' => '3. Kabel Masa',
                    'label' => '3a. Kondisi Kabel Masa (tidak ada yang terkelupas & tidak putus, < 3 sambungan)',
                    'excel_tag' => 'kabel_masa_kondisi',
                    'type' => 'choice',
                    'options' => ['Baik', 'Terkelupas', 'Putus'],
                    'required' => true,
                    'period_scopes' => [self::PERIOD],
                    'photo_rule' => 'optional',
                ],
                [
                    'key' => 'kabel_masa_clamping',
                    'section' => '3. Kabel Masa',
                    'label' => '3b. Clamping Kabel Masa (clamping harus kencang)',
                    'excel_tag' => 'kabel_masa_clamping',
                    'type' => 'choice',
                    'options' => ['Kencang', 'Kendor'],
                    'required' => true,
                    'period_scopes' => [self::PERIOD],
                    'photo_rule' => 'optional',
                ],
                [
                    'key' => 'power_switch',
                    'section' => '4. Kelistrikan & Gas',
                    'label' => '4. Power Switch (saat diaktifkan ke arah ON mesin menyala)',
                    'excel_tag' => 'power_switch',
                    'type' => 'choice',
                    'options' => ['Fungsi', 'Tidak Fungsi'],
                    'required' => true,
                    'period_scopes' => [self::PERIOD],
                    'photo_rule' => 'optional',
                ],
                [
                    'key' => 'selang_argon_mix',
                    'section' => '4. Kelistrikan & Gas',
                    'label' => '5. Selang Argon Mix (pengecekan sambungan menggunakan gas detector)',
                    'excel_tag' => 'selang_argon_mix',
                    'type' => 'choice',
                    'options' => ['Baik', 'Bocor', 'Retak'],
                    'required' => true,
                    'period_scopes' => [self::PERIOD],
                    'photo_rule' => 'optional',
                ],
                [
                    'key' => 'stang_las',
                    'section' => '4. Kelistrikan & Gas',
                    'label' => '6. Stang Las (kondisi baik)',
                    'excel_tag' => 'stang_las',
                    'type' => 'choice',
                    'options' => ['Baik', 'Rusak'],
                    'required' => true,
                    'period_scopes' => [self::PERIOD],
                    'photo_rule' => 'optional',
                ],
                [
                    'key' => 'arus_posisi',
                    'section' => '5. Pengukuran Arus & Tegangan',
                    'label' => '7a. Posisi Pengujian Arus — Dia. Kawat 1.2 mm (Multitester/Tang Ukur)',
                    'excel_tag' => 'arus_posisi',
                    'type' => 'choice',
                    'options' => ['Datar', 'Naik', 'Turun'],
                    'required' => true,
                    'period_scopes' => [self::PERIOD],
                    'photo_rule' => 'optional',
                ],
                [
                    'key' => 'arus_ampere',
                    'section' => '5. Pengukuran Arus & Tegangan',
                    'label' => '7b. Nilai Arus Terukur dalam Ampere (Standar: Datar 160-200 / Naik 120-150 / Turun 125-230)',
                    'excel_tag' => 'arus_ampere',
                    'type' => 'number',
                    'unit' => '',
                    'required' => true,
                    'period_scopes' => [self::PERIOD],
                    'photo_rule' => 'optional',
                ],
                [
                    'key' => 'tegangan_posisi',
                    'section' => '5. Pengukuran Arus & Tegangan',
                    'label' => '8a. Posisi Pengujian Tegangan — Dia. Kawat 1.2 mm (Multitester/Tang Ukur)',
                    'excel_tag' => 'tegangan_posisi',
                    'type' => 'choice',
                    'options' => ['Datar', 'Naik', 'Turun'],
                    'required' => true,
                    'period_scopes' => [self::PERIOD],
                    'photo_rule' => 'optional',
                ],
                [
                    'key' => 'tegangan_volt',
                    'section' => '5. Pengukuran Arus & Tegangan',
                    'label' => '8b. Nilai Tegangan Terukur dalam Volt (Standar: Datar 20-25 / Naik 20-22 / Turun 28-30)',
                    'excel_tag' => 'tegangan_volt',
                    'type' => 'number',
                    'unit' => '',
                    'required' => true,
                    'period_scopes' => [self::PERIOD],
                    'photo_rule' => 'optional',
                ],
                [
                    'key' => 'kondisi_kebersihan',
                    'section' => '6. Kondisi Mesin & Pendukung',
                    'label' => '9a. Kebersihan Mesin (bebas debu, oli, sarang laba-laba)',
                    'excel_tag' => 'kondisi_kebersihan',
                    'type' => 'condition',
                    'allow_na' => false,
                    'required' => true,
                    'period_scopes' => [self::PERIOD],
                    'photo_rule' => 'optional',
                ],
                [
                    'key' => 'kondisi_penampilan_body',
                    'section' => '6. Kondisi Mesin & Pendukung',
                    'label' => '9b. Penampilan Body (body dalam kondisi mulus)',
                    'excel_tag' => 'kondisi_penampilan_body',
                    'type' => 'condition',
                    'allow_na' => false,
                    'required' => true,
                    'period_scopes' => [self::PERIOD],
                    'photo_rule' => 'optional',
                ],
                [
                    'key' => 'kondisi_getaran_mesin',
                    'section' => '6. Kondisi Mesin & Pendukung',
                    'label' => '9c. Getaran Mesin (mesin bergetar halus)',
                    'excel_tag' => 'kondisi_getaran_mesin',
                    'type' => 'choice',
                    'options' => ['Halus', 'Kasar'],
                    'required' => true,
                    'period_scopes' => [self::PERIOD],
                    'photo_rule' => 'optional',
                ],
                [
                    'key' => 'kabel_feeder',
                    'section' => '6. Kondisi Mesin & Pendukung',
                    'label' => '10. Kabel Feeder (maksimal 3 sambungan)',
                    'excel_tag' => 'kabel_feeder',
                    'type' => 'condition',
                    'allow_na' => false,
                    'required' => true,
                    'period_scopes' => [self::PERIOD],
                    'photo_rule' => 'optional',
                ],
                [
                    'key' => 'regulator',
                    'section' => '6. Kondisi Mesin & Pendukung',
                    'label' => '11. Regulator',
                    'excel_tag' => 'regulator',
                    'type' => 'choice',
                    'options' => ['Bersih', 'Kotor', 'Rusak'],
                    'required' => true,
                    'period_scopes' => [self::PERIOD],
                    'photo_rule' => 'optional',
                ],
                [
                    'key' => 'fan',
                    'section' => '6. Kondisi Mesin & Pendukung',
                    'label' => '12. Fan / Kipas Pendingin',
                    'excel_tag' => 'fan',
                    'type' => 'choice',
                    'options' => ['Berputar', 'Tidak Berputar'],
                    'required' => true,
                    'period_scopes' => [self::PERIOD],
                    'photo_rule' => 'optional',
                ],
                [
                    'key' => 'jadwal_blow',
                    'section' => '7. Penutup & Serah Terima',
                    'label' => 'Jadwal Pemeriksaan Mesin / Blow',
                    'excel_tag' => 'jadwal_blow',
                    'type' => 'text',
                    'required' => false,
                    'period_scopes' => [self::PERIOD],
                    'photo_rule' => 'optional',
                ],
                [
                    'key' => 'diterima_oleh',
                    'section' => '7. Penutup & Serah Terima',
                    'label' => 'Diterima Dengan Baik Oleh (PIC Produksi / Area)',
                    'excel_tag' => 'diterima_oleh',
                    'type' => 'text',
                    'required' => false,
                    'period_scopes' => [self::PERIOD],
                    'photo_rule' => 'optional',
                ],
            ],
        ];
    }

    /**
     * Membuat file template Excel (.xlsx) resmi MTC-Fo-002 V1.3/19-03-12
     * ("Lembar 3 Bulan GMAW") siap cetak A4 Portrait dengan seluruh tag [...] tervalidasi.
     */
    public function buildToPath(string $outputPath): void
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator('PT. Hydraxle Perkasa - HPK Maintenance')
            ->setTitle(self::TEMPLATE_NAME)
            ->setSubject('Preventive Maintenance GMAW - '.self::DOCUMENT_CODE);

        $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(self::TEMPLATE_NAME);
        $sheet->setShowGridlines(false);

        $this->configureColumnWidths($sheet);
        $this->configureRowHeights($sheet);
        $this->buildHeaderSection($sheet);
        $this->buildInspectionTable($sheet);
        $this->buildFooterSection($sheet);
        $this->configurePageSetup($sheet);

        $dir = dirname($outputPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
        $writer->save($outputPath);
        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);
    }

    private function configureColumnWidths(Worksheet $sheet): void
    {
        $widths = [
            'A' => 1.8,
            'B' => 4.8,
            'C' => 15.8,
            'D' => 8.5,
            'E' => 9.8,
            'F' => 3.6,
            'G' => 3.6,
            'H' => 3.6,
            'I' => 5.6,
            'J' => 7.2,
            'K' => 3.2,
            'L' => 3.8,
            'M' => 8.2,
            'N' => 3.2,
            'O' => 9.4,
            'P' => 7.4,
            'Q' => 8.0,
            'R' => 4.0,
            'S' => 4.0,
            'T' => 4.4,
            'U' => 4.0,
            'V' => 9.8,
            'W' => 1.8,
        ];

        foreach ($widths as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }
    }

    private function configureRowHeights(Worksheet $sheet): void
    {
        $heights = [
            1 => 16,
            2 => 18,
            3 => 10,
            4 => 8,
            5 => 18,
            6 => 18,
            7 => 18,
            8 => 18,
            9 => 18,
            10 => 18,
            11 => 10,
            12 => 6,
            13 => 30,
            14 => 18,
            15 => 28,
            16 => 24,
            17 => 18,
            18 => 28,
            19 => 24,
            20 => 18,
            21 => 28,
            22 => 24,
            23 => 28,
            24 => 36,
            25 => 24,
            26 => 18,
            27 => 19,
            28 => 19,
            29 => 19,
            30 => 18,
            31 => 19,
            32 => 19,
            33 => 19,
            34 => 18,
            35 => 26,
            36 => 25,
            37 => 25,
            38 => 24,
            39 => 22,
            40 => 22,
            41 => 22,
            42 => 20,
            43 => 20,
            44 => 8,
            45 => 8,
            46 => 17,
            47 => 17,
            48 => 14,
            49 => 14,
            50 => 14,
            51 => 14,
            52 => 17,
            53 => 18,
            54 => 16,
            55 => 16,
        ];

        foreach ($heights as $row => $height) {
            $sheet->getRowDimension($row)->setRowHeight($height);
        }
    }

    private function buildHeaderSection(Worksheet $sheet): void
    {
        // Judul perusahaan & formulir di atas bingkai luar
        $sheet->mergeCells('B1:J1');
        $sheet->setCellValue('B1', 'PT. Hydraxle Perkasa');
        $sheet->getStyle('B1')->applyFromArray([
            'font' => ['name' => 'Arial', 'size' => 11, 'bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $sheet->mergeCells('A2:W3');
        $sheet->setCellValue('A2', 'Daftar Pemeriksaan Berkala Mesin dan Peralatan');
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['name' => 'Arial', 'size' => 13, 'bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        // Metadata kiri
        $metaRows = [
            5 => ['label' => 'Tanggal Pelaksanaan', 'value' => '[tanggal_pemeriksaan]'],
            8 => ['label' => 'Mesin / Peralatan *)', 'value' => '[nama_mesin]'],
            9 => ['label' => 'No. Identitas', 'value' => '[no_mesin]'],
            10 => ['label' => 'Lokasi', 'value' => '[lokasi]'],
        ];

        foreach ($metaRows as $r => $info) {
            $sheet->mergeCells("B{$r}:C{$r}");
            $sheet->setCellValue("B{$r}", $info['label']);
            $sheet->setCellValue("D{$r}", ':');
            $sheet->mergeCells("E{$r}:I{$r}");
            $sheet->setCellValue("E{$r}", $info['value']);

            $sheet->getStyle("B{$r}:C{$r}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getStyle("D{$r}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                ->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getStyle("E{$r}:I{$r}")->applyFromArray([
                'font' => ['bold' => $r === 8 || $r === 9],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN]],
            ]);
        }

        // Waktu Pelaksanaan (baris 6-7)
        $sheet->mergeCells('B6:C6');
        $sheet->setCellValue('B6', 'Waktu Pelaksanaan');
        $sheet->setCellValue('D6', ':');
        $sheet->setCellValue('E6', 'Mulai');
        $sheet->mergeCells('F6:I6');
        $sheet->setCellValue('F6', '[waktu_mulai]');
        $sheet->setCellValue('J6', 'WIB');

        $sheet->setCellValue('E7', 'Selesai');
        $sheet->mergeCells('F7:I7');
        $sheet->setCellValue('F7', '[waktu_selesai]');
        $sheet->setCellValue('J7', 'WIB');

        foreach ([6, 7] as $r) {
            $sheet->getStyle("B{$r}:J{$r}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getStyle("D{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("F{$r}:I{$r}")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN]],
            ]);
            $sheet->getStyle("J{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        }

        // Kotak Periode kanan (K6:V10)
        $sheet->mergeCells('K6:V6');
        $sheet->setCellValue('K6', 'Periode :');
        $sheet->getStyle('K6')->applyFromArray([
            'font' => ['size' => 10, 'bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);

        $sheet->mergeCells('K7:V10');
        $sheet->setCellValue('K7', '[periode]');
        $sheet->getStyle('K7')->applyFromArray([
            'font' => ['size' => 16, 'bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $sheet->getStyle('K6:V10')->applyFromArray([
            'borders' => ['outline' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
    }

    private function buildInspectionTable(Worksheet $sheet): void
    {
        // Header tabel (baris 13)
        $sheet->setCellValue('B13', 'No');
        $sheet->mergeCells('C13:D13');
        $sheet->setCellValue('C13', 'Item Pemeriksaan');
        $sheet->mergeCells('E13:J13');
        $sheet->setCellValue('E13', 'Standar Pemeriksaan');
        $sheet->mergeCells('K13:M13');
        $sheet->setCellValue('K13', 'Standar');
        $sheet->mergeCells('N13:Q13');
        $sheet->setCellValue('N13', 'Hasil Pemeriksaan');
        $sheet->mergeCells('R13:V13');
        $sheet->setCellValue('R13', 'Tindakan Pemeriksaan');

        $sheet->getStyle('B13:V13')->applyFromArray([
            'font' => ['bold' => true, 'size' => 10],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'F1F5F9'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN],
            ],
        ]);

        // Helper baris judul grup (No 1, 2, 3, 7, 8, 9)
        $writeGroupRow = function (int $row, string $no, string $title, string $standar = '') use ($sheet): void {
            $sheet->setCellValue("B{$row}", $no);
            $sheet->mergeCells("C{$row}:J{$row}");
            $sheet->setCellValue("C{$row}", $title);
            $sheet->mergeCells("K{$row}:M{$row}");
            $sheet->setCellValue("K{$row}", $standar);
            $sheet->mergeCells("N{$row}:Q{$row}");
            $sheet->mergeCells("R{$row}:V{$row}");

            $sheet->getStyle("B{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getStyle("B{$row}:C{$row}")->getFont()->setBold(true);
            $sheet->getStyle("C{$row}:J{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getStyle("K{$row}:M{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getStyle("B{$row}:V{$row}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        };

        // Helper baris sub-item (tanpa nomor di kolom B) atau single-item (dengan nomor di kolom B)
        $writeStandardRow = function (
            int $row,
            ?string $no,
            string $itemLabel,
            string $standarDesc,
            string $standarShort,
            string $resultTag,
            string $actionTag,
            bool $mergeItemAcrossDesc = false
        ) use ($sheet): void {
            if ($no !== null) {
                $sheet->setCellValue("B{$row}", $no);
                $sheet->getStyle("B{$row}")->getFont()->setBold(true);
            }
            $sheet->getStyle("B{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);

            if ($mergeItemAcrossDesc) {
                $sheet->mergeCells("C{$row}:J{$row}");
                $sheet->setCellValue("C{$row}", $itemLabel);
                $sheet->getStyle("C{$row}:J{$row}")->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_LEFT)
                    ->setVertical(Alignment::VERTICAL_CENTER)
                    ->setWrapText(true);
            } else {
                $sheet->mergeCells("C{$row}:D{$row}");
                $sheet->setCellValue("C{$row}", $itemLabel);
                $sheet->mergeCells("E{$row}:J{$row}");
                $sheet->setCellValue("E{$row}", $standarDesc);

                $sheet->getStyle("C{$row}:D{$row}")->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_LEFT)
                    ->setVertical(Alignment::VERTICAL_CENTER)
                    ->setWrapText(true);
                $sheet->getStyle("E{$row}:J{$row}")->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_LEFT)
                    ->setVertical(Alignment::VERTICAL_CENTER)
                    ->setWrapText(true);
            }

            $sheet->mergeCells("K{$row}:M{$row}");
            $sheet->setCellValue("K{$row}", $standarShort);
            $sheet->getStyle("K{$row}:M{$row}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                ->setVertical(Alignment::VERTICAL_CENTER)
                ->setWrapText(true);

            $sheet->mergeCells("N{$row}:Q{$row}");
            $sheet->setCellValue("N{$row}", $resultTag);
            $sheet->getStyle("N{$row}:Q{$row}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                ->setVertical(Alignment::VERTICAL_CENTER)
                ->setWrapText(true);

            $sheet->mergeCells("R{$row}:V{$row}");
            $sheet->setCellValue("R{$row}", $actionTag);
            $sheet->getStyle("R{$row}:V{$row}")->getFont()->setSize(9);
            $sheet->getStyle("R{$row}:V{$row}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_LEFT)
                ->setVertical(Alignment::VERTICAL_CENTER)
                ->setWrapText(true);

            $sheet->getStyle("B{$row}:V{$row}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        };

        // 1. Kabel Power
        $writeGroupRow(14, '1', 'Kabel Power');
        $sheet->mergeCells('B15:B16');
        $writeStandardRow(15, null, 'a. Kondisi kabel', 'Kabel tidak ada yang terkelupas & tidak putus', 'Kabel utuh', '[kabel_power_kondisi]', '[kabel_power_kondisi_catatan]');
        $writeStandardRow(16, null, 'b. Clamping', 'Clamping harus kencang', 'Kencang', '[kabel_power_clamping]', '[kabel_power_clamping_catatan]');

        // 2. Kabel Stang Las
        $writeGroupRow(17, '2', 'Kabel Stang Las');
        $sheet->mergeCells('B18:B19');
        $writeStandardRow(18, null, 'a. Kondisi kabel', 'Kabel tidak ada yang terkelupas & tidak putus', 'Kabel utuh', '[kabel_stang_las_kondisi]', '[kabel_stang_las_kondisi_catatan]');
        $writeStandardRow(19, null, 'b. Clamping', 'Clamping harus kencang', 'Kencang', '[kabel_stang_las_clamping]', '[kabel_stang_las_clamping_catatan]');

        // 3. Kabel Masa
        $writeGroupRow(20, '3', 'Kabel Masa', '< 3');
        $sheet->mergeCells('B21:B22');
        $writeStandardRow(21, null, 'a. Kondisi kabel', 'Kabel tidak ada yang terkelupas & tidak putus', 'Kabel utuh', '[kabel_masa_kondisi]', '[kabel_masa_kondisi_catatan]');
        $writeStandardRow(22, null, 'b. Clamping', 'Clamping harus kencang', 'Kencang', '[kabel_masa_clamping]', '[kabel_masa_clamping_catatan]');

        // 4, 5, 6
        $writeStandardRow(23, '4', 'Power switch', 'Saat di aktifkan ke arah on mesin menyala', 'Berfungsi', '[power_switch]', '[power_switch_catatan]');
        $writeStandardRow(24, '5', 'Selang Argon Mix', 'Dilakukan pengecekan pada sambungan selang Argon Mix menggunakan gas detector', 'Baik', '[selang_argon_mix]', '[selang_argon_mix_catatan]');
        $writeStandardRow(25, '6', 'Stang Las', 'Kondisi baik', 'Baik', '[stang_las]', '[stang_las_catatan]');

        // 7. Arus (Ampere) — 3 baris rentang Datar / Naik / Turun
        $writeGroupRow(26, '7', 'Arus ( Ampere )');
        $this->writeMeasurementBlock(
            $sheet,
            27,
            'a. Dia. kawat 1.2 mm',
            [['Datar', '160-200'], ['Naik', '120-150'], ['Turun', '125-230']],
            'Diperiksa dengan menggunakan Multitester/Tang ukur',
            'In range',
            '[arus_posisi]',
            '[arus_ampere]',
            'Ampere',
            '[arus_ampere_catatan]'
        );

        // 8. Tegangan (Volt) — 3 baris rentang Datar / Naik / Turun
        $writeGroupRow(30, '8', 'Tegangan ( Volt )');
        $this->writeMeasurementBlock(
            $sheet,
            31,
            'a. Dia. kawat 1.2 mm',
            [['Datar', '20-25'], ['Naik', '20-22'], ['Turun', '28-30']],
            'Diperiksa dengan menggunakan Multitester/Tang ukur',
            'In range',
            '[tegangan_posisi]',
            '[tegangan_volt]',
            'Volt',
            '[tegangan_volt_catatan]'
        );

        // 9. Kondisi Mesin
        $writeGroupRow(34, '9', 'Kondisi Mesin');
        $sheet->mergeCells('B35:B37');
        $writeStandardRow(35, null, 'a. Kebersihan', 'Mesin bebas debu, oli, sarang laba-laba', 'Tidak kotor', '[kondisi_kebersihan]', '[kondisi_kebersihan_catatan]');
        $writeStandardRow(36, null, 'b. Penampilan body', 'Body dalam kondisi mulus', 'Baik', '[kondisi_penampilan_body]', '[kondisi_penampilan_body_catatan]');
        $writeStandardRow(37, null, 'c. Getaran mesin', 'Mesin bergetar halus', 'Getaran halus', '[kondisi_getaran_mesin]', '[kondisi_getaran_mesin_catatan]');

        // 10, 11, 12
        $writeStandardRow(38, '10', 'Kabel Feeder Maksimal 3 Sambungan', '', 'Maks 3', '[kabel_feeder]', '[kabel_feeder_catatan]', true);
        $writeStandardRow(39, '11', 'Regulator', '', 'OK', '[regulator]', '[regulator_catatan]', true);
        $writeStandardRow(40, '12', 'Fan', '', 'OK', '[fan]', '[fan_catatan]', true);

        // * Jadwal Pemeriksaan Mesin / Blow
        $sheet->setCellValue('B41', '*');
        $sheet->getStyle('B41')->getFont()->setBold(true);
        $sheet->getStyle('B41')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->mergeCells('C41:M41');
        $sheet->setCellValue('C41', 'Jadwal Pemeriksaan Mesin / Blow');
        $sheet->getStyle('C41:M41')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->mergeCells('N41:V41');
        $sheet->setCellValue('N41', '[jadwal_blow]');
        $sheet->getStyle('N41:V41')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setVertical(Alignment::VERTICAL_CENTER)->setIndent(1)->setWrapText(true);
        $sheet->getStyle('B41:V41')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        // Keterangan umum (baris 42-43)
        $sheet->mergeCells('B42:C42');
        $sheet->setCellValue('B42', 'Keterangan :');
        $sheet->getStyle('B42')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setVertical(Alignment::VERTICAL_TOP);
        $sheet->mergeCells('D42:V43');
        $sheet->setCellValue('D42', '[catatan]');
        $sheet->getStyle('D42:V43')->applyFromArray([
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical' => Alignment::VERTICAL_TOP,
                'wrapText' => true,
            ],
            'borders' => [
                'bottom' => ['borderStyle' => Border::BORDER_DOTTED],
            ],
        ]);
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $ranges
     */
    private function writeMeasurementBlock(
        Worksheet $sheet,
        int $startRow,
        string $subLabel,
        array $ranges,
        string $methodText,
        string $standarText,
        string $posTag,
        string $valueTag,
        string $unitLabel,
        string $actionTag
    ): void {
        $endRow = $startRow + 2;

        $sheet->mergeCells("B{$startRow}:B{$endRow}");
        $sheet->mergeCells("C{$startRow}:C{$endRow}");
        $sheet->setCellValue("C{$startRow}", $subLabel);

        foreach ($ranges as $offset => [$posName, $rangeText]) {
            $r = $startRow + $offset;
            $sheet->setCellValue("D{$r}", $posName);
            $sheet->setCellValue("E{$r}", $rangeText);
            $sheet->getStyle("D{$r}:E{$r}")->applyFromArray([
                'font' => ['size' => 9.5],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
            ]);
        }

        $sheet->mergeCells("F{$startRow}:J{$endRow}");
        $sheet->setCellValue("F{$startRow}", $methodText);

        $sheet->mergeCells("K{$startRow}:M{$endRow}");
        $sheet->setCellValue("K{$startRow}", $standarText);

        $sheet->mergeCells("N{$startRow}:O{$endRow}");
        $sheet->setCellValue("N{$startRow}", $posTag);

        $sheet->mergeCells("P{$startRow}:P{$endRow}");
        $sheet->setCellValue("P{$startRow}", $valueTag);

        $sheet->mergeCells("Q{$startRow}:Q{$endRow}");
        $sheet->setCellValue("Q{$startRow}", $unitLabel);

        $sheet->mergeCells("R{$startRow}:V{$endRow}");
        $sheet->setCellValue("R{$startRow}", $actionTag);

        $sheet->getStyle("B{$startRow}:V{$endRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        $sheet->getStyle("C{$startRow}")->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_LEFT)
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(true);
        $sheet->getStyle("F{$startRow}:J{$endRow}")->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_LEFT)
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(true);
        $sheet->getStyle("K{$startRow}:Q{$endRow}")->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(true);
        $sheet->getStyle("P{$startRow}")->getFont()->setBold(true);
        $sheet->getStyle("R{$startRow}:V{$endRow}")->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_LEFT)
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(true);
    }

    private function buildFooterSection(Worksheet $sheet): void
    {
        // Kotak kiri: Diterima dengan baik oleh (B46:F53)
        $sheet->mergeCells('B46:F46');
        $sheet->setCellValue('B46', 'Diterima dengan baik oleh');
        $sheet->getStyle('B46:F46')->applyFromArray([
            'font' => ['size' => 9.5, 'bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);

        $sheet->mergeCells('B47:F51');
        $sheet->mergeCells('B52:F52');
        $sheet->setCellValue('B52', '[diterima_oleh]');
        $sheet->getStyle('B52:F52')->applyFromArray([
            'font' => ['size' => 9.5, 'bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $sheet->mergeCells('B53:C53');
        $sheet->setCellValue('B53', 'Jam');
        $sheet->mergeCells('D53:F53');
        $sheet->setCellValue('D53', 'Tanggal');
        $sheet->getStyle('B53:F53')->applyFromArray([
            'font' => ['size' => 9],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN]],
        ]);

        $sheet->getStyle('B46:F53')->applyFromArray([
            'borders' => ['outline' => ['borderStyle' => Border::BORDER_THIN]],
        ]);

        // Kotak kanan: Dibuat oleh | Diperiksa oleh | Disetujui oleh (I47:V53)
        $sigCols = [
            ['range' => 'I47:M47', 'sig' => 'I48:M52', 'name' => 'I53:M53', 'header' => 'Dibuat oleh', 'sigTag' => '', 'nameTag' => '[dibuat_oleh]'],
            ['range' => 'N47:Q47', 'sig' => 'N48:Q52', 'name' => 'N53:Q53', 'header' => 'Diperiksa oleh', 'sigTag' => '[ttd_pemeriksa]', 'nameTag' => '[diperiksa_oleh]'],
            ['range' => 'R47:V47', 'sig' => 'R48:V52', 'name' => 'R53:V53', 'header' => 'Disetujui oleh', 'sigTag' => '[ttd_penyetuju]', 'nameTag' => '[disetujui_oleh]'],
        ];

        foreach ($sigCols as $col) {
            $headerStart = explode(':', $col['range'])[0];
            $sigStart = explode(':', $col['sig'])[0];
            $nameStart = explode(':', $col['name'])[0];

            $sheet->mergeCells($col['range']);
            $sheet->setCellValue($headerStart, $col['header']);
            $sheet->getStyle($col['range'])->applyFromArray([
                'font' => ['size' => 10, 'bold' => true],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            ]);

            $sheet->mergeCells($col['sig']);
            if ($col['sigTag'] !== '') {
                $sheet->setCellValue($sigStart, $col['sigTag']);
            }
            $sheet->getStyle($col['sig'])->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders' => ['outline' => ['borderStyle' => Border::BORDER_THIN]],
            ]);

            $sheet->mergeCells($col['name']);
            $sheet->setCellValue($nameStart, $col['nameTag']);
            $sheet->getStyle($col['name'])->applyFromArray([
                'font' => ['size' => 9.5, 'bold' => true],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            ]);
        }

        // Catatan & Nomor Dokumen ISO
        $sheet->mergeCells('B54:K54');
        $sheet->setCellValue('B54', 'Catatan :  *) Coret yang tidak perlu');
        $sheet->getStyle('B54')->applyFromArray([
            'font' => ['size' => 9, 'italic' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        // Bingkai luar dokumen (A4:W54)
        $sheet->getStyle('A4:W54')->applyFromArray([
            'borders' => ['outline' => ['borderStyle' => Border::BORDER_THIN]],
        ]);

        // Kode dokumen di luar bingkai kiri bawah persis seperti asli
        $sheet->mergeCells('B55:K55');
        $sheet->setCellValue('B55', self::DOCUMENT_CODE);
        $sheet->getStyle('B55')->applyFromArray([
            'font' => ['size' => 9.5, 'bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
    }

    private function configurePageSetup(Worksheet $sheet): void
    {
        $pageSetup = $sheet->getPageSetup();
        $pageSetup->setOrientation(PageSetup::ORIENTATION_PORTRAIT);
        $pageSetup->setPaperSize(PageSetup::PAPERSIZE_A4);
        $pageSetup->setFitToPage(true);
        $pageSetup->setFitToWidth(1);
        $pageSetup->setFitToHeight(1);
        $pageSetup->setPrintArea('A1:W55');
        $pageSetup->setHorizontalCentered(true);

        $margins = $sheet->getPageMargins();
        $margins->setTop(0.25);
        $margins->setBottom(0.25);
        $margins->setLeft(0.25);
        $margins->setRight(0.25);
        $margins->setHeader(0.1);
        $margins->setFooter(0.1);
    }
}
