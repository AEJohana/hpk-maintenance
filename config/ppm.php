<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Format Penomoran NO. P/P (Permohonan Perbaikan Mesin / Alat)
    |--------------------------------------------------------------------------
    | Placeholder yang didukung oleh App\Services\PpmNumberGenerator:
    |   {seq:3}       -> Nomor urut 3 digit (001, 002, ...)
    |   {seq:4}       -> Nomor urut 4 digit (0001, 0002, ...)
    |   {month}       -> Bulan 2 digit (01-12)
    |   {roman_month} -> Bulan angka Romawi (I-XII)
    |   {year}        -> Tahun 4 digit (2026)
    |   {short_year}  -> Tahun 2 digit (26)
    */
    'number_format' => env('PPM_NUMBER_FORMAT', '{seq:3}/PP/{roman_month}/{year}'),

    /*
    |--------------------------------------------------------------------------
    | Periode Reset Nomor Urut
    |--------------------------------------------------------------------------
    | Pilihan: 'monthly' (reset tiap awal bulan) atau 'yearly' (reset tiap tahun)
    */
    'reset_period' => env('PPM_NUMBER_RESET', 'monthly'),
];
