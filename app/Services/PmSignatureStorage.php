<?php

namespace App\Services;

use App\Models\PmReport;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PmSignatureStorage
{
    private const MAX_BYTES = 524288; // 512 KB
    private const PNG_MAGIC = "\x89PNG\r\n\x1a\n";

    /**
     * Validasi payload base64 PNG dari kanvas tanda tangan dan simpan secara privat.
     */
    public function store(PmReport $report, string $slot, ?string $dataUrl, string $field = 'signature'): string
    {
        if (! array_key_exists($slot, PmReport::SIGNATURE_SLOTS)) {
            throw ValidationException::withMessages([$field => 'Slot tanda tangan PM tidak dikenali.']);
        }

        $trimmed = trim((string) $dataUrl);
        if ($trimmed === '' || ! str_starts_with($trimmed, 'data:image/png;base64,')) {
            throw ValidationException::withMessages([
                $field => 'Tanda tangan kanvas wajib diisi sebelum melanjutkan.',
            ]);
        }

        $encoded = substr($trimmed, strlen('data:image/png;base64,'));
        $binary = base64_decode($encoded, true);

        if ($binary === false || strlen($binary) < 64 || strlen($binary) > self::MAX_BYTES) {
            throw ValidationException::withMessages([
                $field => 'Format atau ukuran gambar tanda tangan tidak valid.',
            ]);
        }

        if (! str_starts_with($binary, self::PNG_MAGIC)) {
            throw ValidationException::withMessages([
                $field => 'Gambar tanda tangan harus berupa berkas PNG yang valid.',
            ]);
        }

        $path = "pm-signatures/{$report->id}/{$slot}.png";
        Storage::disk('local')->put($path, $binary);

        return $path;
    }
}
