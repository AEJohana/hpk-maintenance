<?php

namespace App\Services;

use App\Models\Inspection;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class InspectionPhotoService
{
    private const MAX_DIMENSION = 1920;

    public function storeWatermarked(
        UploadedFile $file,
        Inspection $inspection,
        User $actor,
        string $directory = 'inspection-photos',
        ?Carbon $capturedAt = null
    ): string {
        $timestamp = ($capturedAt ? $capturedAt->copy() : now())
            ->timezone(config('app.timezone', 'Asia/Jakarta'));

        if (! extension_loaded('gd')) {
            return $file->store($directory, 'local');
        }

        $realPath = $file->getRealPath();
        $raw = $realPath ? @file_get_contents($realPath) : false;
        if ($raw === false || $raw === '') {
            return $file->store($directory, 'local');
        }

        $image = @imagecreatefromstring($raw);
        if (! $image) {
            return $file->store($directory, 'local');
        }

        // Preserve true-color canvas for alpha blending
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        // Auto-rotate smartphone JPEG captures using EXIF orientation
        $image = $this->applyExifOrientation($image, $realPath);

        // Cap extreme resolutions to keep uploads fast and compact
        $image = $this->resizeIfNeeded($image, self::MAX_DIMENSION);

        // Stamp bottom timestamp & audit metadata watermark
        $lines = $this->buildWatermarkLines($inspection, $actor, $timestamp);
        $this->drawWatermark($image, $lines);

        ob_start();
        imagejpeg($image, null, 88);
        $encoded = ob_get_clean();
        imagedestroy($image);

        if ($encoded === false || $encoded === '') {
            return $file->store($directory, 'local');
        }

        $path = trim($directory, '/').'/'.Str::uuid().'.jpg';
        Storage::disk('local')->put($path, $encoded);

        return $path;
    }

    public function buildWatermarkLines(Inspection $inspection, User $actor, Carbon $capturedAt): array
    {
        $inspection->loadMissing(['machine.location', 'ownerLocation']);
        $machine = $inspection->machine;

        $machineCode = $machine?->code ?: '-';
        $machineName = $machine?->name ?: 'Mesin';
        $lineName = $inspection->ownerLocation?->name ?: ($machine?->location?->name ?: '-');
        $actorName = trim((string) $actor->name) ?: 'Operator';

        return [
            $capturedAt->format('d/m/Y H:i:s').' WIB  |  HPK MAINTENANCE',
            "Mesin: {$machineCode} - {$machineName}",
            "Line: {$lineName}  |  Pelaksana: {$actorName}",
        ];
    }

    private function applyExifOrientation($image, string $path)
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $orientation = (int) ($exif['Orientation'] ?? 1);

        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = @imagerotate($image, $angle, 0);
        if ($rotated) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }

    private function resizeIfNeeded($image, int $maxDim)
    {
        $w = imagesx($image);
        $h = imagesy($image);
        if ($w <= $maxDim && $h <= $maxDim) {
            return $image;
        }

        $ratio = min($maxDim / max(1, $w), $maxDim / max(1, $h));
        $newW = max(1, (int) round($w * $ratio));
        $newH = max(1, (int) round($h * $ratio));

        $resized = imagecreatetruecolor($newW, $newH);
        imagealphablending($resized, true);
        imagecopyresampled($resized, $image, 0, 0, 0, 0, $newW, $newH, $w, $h);
        imagedestroy($image);

        return $resized;
    }

    private function drawWatermark($image, array $lines): void
    {
        $w = imagesx($image);
        $h = imagesy($image);

        imagealphablending($image, true);

        // Industrial Navy semi-transparent backdrop + Safety Amber top border
        $bgColor = imagecolorallocatealpha($image, 15, 37, 68, 28);
        $amberColor = imagecolorallocate($image, 245, 158, 11);
        $whiteColor = imagecolorallocate($image, 255, 255, 255);
        $mutedColor = imagecolorallocate($image, 226, 232, 240);

        $fontPath = $this->resolveFontPath();
        $padX = max(10, (int) round($w * 0.02));
        $padY = max(8, (int) round($h * 0.015));
        $stripeH = max(3, (int) round($h * 0.004));

        if ($fontPath !== null && function_exists('imagettftext')) {
            $fontSize = max(9, min(24, (int) round($w * 0.019)));
            $lineHeight = (int) round($fontSize * 1.48);

            // Shrink font size if longest line exceeds available width
            $maxAllowedWidth = max(60, $w - ($padX * 2));
            while ($fontSize > 8) {
                $widest = 0;
                foreach ($lines as $line) {
                    $box = @imagettfbbox($fontSize, 0, $fontPath, $line);
                    if ($box) {
                        $widest = max($widest, abs($box[4] - $box[0]));
                    }
                }
                if ($widest <= $maxAllowedWidth) {
                    break;
                }
                $fontSize--;
                $lineHeight = (int) round($fontSize * 1.48);
            }

            $barH = min($h, ($padY * 2) + (count($lines) * $lineHeight) + $stripeH);
            $barTop = max(0, $h - $barH);

            imagefilledrectangle($image, 0, $barTop, $w, $h, $bgColor);
            imagefilledrectangle($image, 0, $barTop, $w, min($h, $barTop + $stripeH), $amberColor);

            $y = $barTop + $stripeH + $padY + $fontSize;
            foreach ($lines as $idx => $line) {
                $color = $idx === 0 ? $amberColor : ($idx === 1 ? $whiteColor : $mutedColor);
                @imagettftext($image, $fontSize, 0, $padX, $y, $color, $fontPath, $line);
                $y += $lineHeight;
            }

            return;
        }

        // Fallback to built-in GD bitmap font if no TTF font is accessible
        $gdFont = $w >= 700 ? 5 : ($w >= 420 ? 3 : 2);
        $charH = imagefontheight($gdFont);
        $charW = imagefontwidth($gdFont);
        $lineGap = 4;
        $barH = min($h, ($padY * 2) + (count($lines) * ($charH + $lineGap)) + $stripeH);
        $barTop = max(0, $h - $barH);

        imagefilledrectangle($image, 0, $barTop, $w, $h, $bgColor);
        imagefilledrectangle($image, 0, $barTop, $w, min($h, $barTop + $stripeH), $amberColor);

        $maxChars = max(10, (int) floor(($w - ($padX * 2)) / max(1, $charW)));
        $y = $barTop + $stripeH + $padY;
        foreach ($lines as $idx => $line) {
            $color = $idx === 0 ? $amberColor : ($idx === 1 ? $whiteColor : $mutedColor);
            $clipped = mb_strlen($line) > $maxChars ? mb_substr($line, 0, $maxChars - 3).'...' : $line;
            imagestring($image, $gdFont, $padX, $y, $clipped, $color);
            $y += $charH + $lineGap;
        }
    }

    private function resolveFontPath(): ?string
    {
        $candidates = [
            'C:/Windows/Fonts/segoeuib.ttf',
            'C:/Windows/Fonts/arialbd.ttf',
            'C:/Windows/Fonts/arial.ttf',
            'C:/Windows/Fonts/calibrib.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
            '/usr/share/fonts/truetype/freefont/FreeSansBold.ttf',
        ];

        foreach ($candidates as $path) {
            if (@is_file($path) && @fopen($path, 'rb')) {
                return $path;
            }
        }

        return null;
    }
}
