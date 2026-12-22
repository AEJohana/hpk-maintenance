<?php

namespace App\Services;

use App\Models\RepairRequest;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SignatureStorage
{
    private const MAX_BYTES = 524288; // 512 KB
    private const PNG_MAGIC = "\x89PNG\r\n\x1a\n";

    /**
     * Validasi payload base64 PNG dari canvas dan simpan ke storage privat.
     */
    public function store(RepairRequest $repairRequest, string $slot, ?string $dataUrl, string $field = 'signature'): string
    {
        if (! array_key_exists($slot, RepairRequest::SIGNATURE_SLOTS)) {
            throw ValidationException::withMessages([$field => 'Slot tanda tangan tidak dikenali.']);
        }

        $trimmed = trim((string) $dataUrl);
        if ($trimmed === '' || ! str_starts_with($trimmed, 'data:image/png;base64,')) {
            throw ValidationException::withMessages([
                $field => 'Tanda tangan wajib diisi menggunakan kotak tanda tangan.',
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

        $path = "ppm-signatures/{$repairRequest->id}/{$slot}.png";
        Storage::disk('local')->put($path, $binary);

        return $path;
    }
}
