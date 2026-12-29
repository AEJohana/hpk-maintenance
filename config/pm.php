<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Periode Preventive Maintenance yang Didukung
    |--------------------------------------------------------------------------
    */
    'periods' => [
        '1_bulan' => '1 Bulan',
        '3_bulan' => '3 Bulan',
        '6_bulan' => '6 Bulan',
        '1_tahun' => '1 Tahun',
    ],

    /*
    |--------------------------------------------------------------------------
    | Konversi Excel (.xlsx) -> PDF via LibreOffice Headless (Opsional/Hybrid)
    |--------------------------------------------------------------------------
    | Kosongkan agar sistem mendeteksi otomatis (/usr/bin/soffice,
    | /usr/bin/libreoffice, atau instalasi Windows). Jika tidak tersedia,
    | sistem otomatis fallback ke output Excel (.xlsx) tanpa error.
    */
    'soffice_path' => env('PM_SOFFICE_PATH', ''),
    'soffice_timeout' => (int) env('PM_SOFFICE_TIMEOUT', 45),

    /*
    |--------------------------------------------------------------------------
    | Batasan File & Kebijakan Operasional PM
    |--------------------------------------------------------------------------
    */
    'max_template_kb' => (int) env('PM_MAX_TEMPLATE_KB', 10240), // 10 MB
    'max_photo_kb' => (int) env('PM_MAX_PHOTO_KB', 5120),       // 5 MB
    'max_batch_zip' => (int) env('PM_MAX_BATCH_ZIP', 100),
    'temp_ttl_minutes' => (int) env('PM_TEMP_TTL_MINUTES', 60),

    /*
    |--------------------------------------------------------------------------
    | Kebijakan Input & Penolakan Laporan PM
    |--------------------------------------------------------------------------
    | - allow_manual_machine_select: false -> wajib melalui Scan QR (lookup=qr)
    | - allow_resubmit_rejected: false -> laporan ditolak berhenti permanen
    |   (teknisi membuat laporan PM baru jika ingin mengulang pemeriksaan)
    | - require_approval_signature: true -> wajib tanda tangan kanvas PNG saat
    |   meloloskan Pemeriksaan (Tahap 1) dan menyetujui Persetujuan (Tahap 2)
    */
    'allow_manual_machine_select' => (bool) env('PM_ALLOW_MANUAL_SELECT', false),
    'allow_resubmit_rejected' => (bool) env('PM_ALLOW_RESUBMIT_REJECTED', false),
    'require_approval_signature' => (bool) env('PM_REQUIRE_APPROVAL_SIGNATURE', true),
];
