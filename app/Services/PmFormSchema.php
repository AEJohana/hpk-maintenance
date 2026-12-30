<?php

namespace App\Services;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PmFormSchema
{
    public const FIELD_TYPES = [
        'condition' => 'Kondisi (OK / NG / N/A)',
        'choice' => 'Pilihan Ganda',
        'number' => 'Angka / Pengukuran',
        'text' => 'Teks Singkat',
        'textarea' => 'Catatan / Paragraf',
        'date' => 'Tanggal',
    ];

    public const PHOTO_RULES = [
        'optional' => 'Opsional',
        'required_on_ng' => 'Wajib jika NG',
        'required' => 'Selalu Wajib',
    ];

    /**
     * Normalisasi daftar field form Preventive Maintenance agar konsisten
     * untuk penyimpanan, rendering form, snapshot laporan, dan pemetaan tag Excel.
     */
    public static function normalize(array $items): array
    {
        $normalized = [];
        $usedKeys = [];
        $validPeriods = array_keys(config('pm.periods', ['1_bulan' => '1 Bulan', '3_bulan' => '3 Bulan', '6_bulan' => '6 Bulan', '1_tahun' => '1 Tahun']));

        foreach (array_values($items) as $index => $raw) {
            if (! is_array($raw)) {
                continue;
            }

            $label = trim((string) ($raw['label'] ?? $raw['title'] ?? ''));
            if ($label === '') {
                continue;
            }

            $type = (string) ($raw['type'] ?? 'condition');
            if (! array_key_exists($type, self::FIELD_TYPES)) {
                $type = 'condition';
            }

            $key = self::uniqueKey(trim((string) ($raw['key'] ?? '')), $label, $index + 1, $usedKeys);
            $section = trim((string) ($raw['section'] ?? ''));
            $excelTag = trim((string) ($raw['excel_tag'] ?? ''));
            if ($excelTag === '') {
                $excelTag = $label;
            }
            $noteTag = trim((string) ($raw['note_tag'] ?? ''));

            $options = [];
            if ($type === 'condition') {
                $allowNa = filter_var($raw['allow_na'] ?? true, FILTER_VALIDATE_BOOLEAN);
                $options = $allowNa ? ['OK', 'NG', 'NA'] : ['OK', 'NG'];
            } elseif ($type === 'choice') {
                $rawOptions = $raw['options'] ?? [];
                if (is_string($rawOptions)) {
                    $rawOptions = preg_split('/[\r\n,;]+/', $rawOptions) ?: [];
                }
                if (is_array($rawOptions)) {
                    foreach ($rawOptions as $opt) {
                        $optClean = trim((string) $opt);
                        if ($optClean !== '' && ! in_array($optClean, $options, true)) {
                            $options[] = $optClean;
                        }
                    }
                }
                if ($options === []) {
                    $options = ['OK', 'NG'];
                }
            }

            $rawScopes = $raw['period_scopes'] ?? [];
            if (is_string($rawScopes)) {
                $rawScopes = array_filter(array_map('trim', explode(',', $rawScopes)));
            }
            $periodScopes = [];
            if (is_array($rawScopes)) {
                foreach ($rawScopes as $p) {
                    $pStr = trim((string) $p);
                    if (in_array($pStr, $validPeriods, true) && ! in_array($pStr, $periodScopes, true)) {
                        $periodScopes[] = $pStr;
                    }
                }
            }

            $photoRule = (string) ($raw['photo_rule'] ?? 'optional');
            if (! array_key_exists($photoRule, self::PHOTO_RULES)) {
                $photoRule = 'optional';
            }

            $item = [
                'key' => $key,
                'section' => $section,
                'label' => $label,
                'excel_tag' => $excelTag,
                'type' => $type,
                'options' => $options,
                'allow_na' => $type === 'condition' ? in_array('NA', $options, true) : false,
                'unit' => $type === 'number' ? trim((string) ($raw['unit'] ?? '')) : '',
                'required' => array_key_exists('required', $raw)
                    ? filter_var($raw['required'], FILTER_VALIDATE_BOOLEAN)
                    : true,
                'period_scopes' => $periodScopes,
                'photo_rule' => $photoRule,
            ];

            if ($noteTag !== '') {
                $item['note_tag'] = $noteTag;
            }

            $normalized[] = $item;
        }

        return $normalized;
    }

    /**
     * Filter daftar field yang berlaku untuk periode tertentu.
     * Field dengan `period_scopes` kosong dianggap berlaku di seluruh periode.
     */
    public static function fieldsForPeriod(array $items, ?string $period): array
    {
        $normalized = self::normalize($items);
        if (! $period) {
            return $normalized;
        }

        return array_values(array_filter($normalized, static function (array $field) use ($period): bool {
            $scopes = $field['period_scopes'] ?? [];

            return $scopes === [] || in_array($period, $scopes, true);
        }));
    }

    /**
     * Kelompokkan field berdasarkan `section` agar nyaman ditampilkan di UI.
     */
    public static function groupBySection(array $fields): array
    {
        $groups = [];
        foreach ($fields as $field) {
            $section = trim((string) ($field['section'] ?? ''));
            $groupTitle = $section !== '' ? $section : 'Pemeriksaan Umum';
            $groups[$groupTitle][] = $field;
        }

        return $groups;
    }

    /**
     * Normalisasi teks tag untuk pencocokan antara pertanyaan Form dan tag [...] di Excel.
     * Selaras dengan `_cleanTextBrutal` pada DataRouting.js + tahan tanda kutip inci.
     */
    public static function cleanTag(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        $clean = mb_strtolower($text, 'UTF-8');
        $clean = str_replace(['[', ']', '"', '“', '”', '’', '`'], '', $clean);
        $clean = (string) preg_replace('/\r?\n|\r/', ' ', $clean);
        $clean = (string) preg_replace('/^[0-9a-z]+\.\s*/i', '', $clean);
        $clean = (string) preg_replace('/\s+/', ' ', $clean);

        return trim($clean);
    }

    /**
     * Validasi jawaban untuk penyimpanan draft maupun submit final.
     *
     * @param  array<int, array<string, mixed>>  $fields
     * @param  array<string, mixed>  $rawAnswers
     * @param  array<string, string>  $existingPhotos
     * @param  array<string, mixed>  $uploadedPhotos
     * @return array<string, array{value: string, note: string}>
     */
    public static function validateAnswers(
        array $fields,
        array $rawAnswers,
        bool $strictSubmit,
        array $existingPhotos = [],
        array $uploadedPhotos = []
    ): array {
        $cleanAnswers = [];
        $errors = [];

        foreach ($fields as $field) {
            $key = $field['key'];
            $label = $field['label'];
            $type = $field['type'] ?? 'condition';
            $entry = $rawAnswers[$key] ?? [];
            $value = is_array($entry)
                ? trim((string) ($entry['value'] ?? ''))
                : trim((string) $entry);
            $note = is_array($entry)
                ? trim((string) ($entry['note'] ?? ''))
                : '';

            if ($type === 'condition' && $value !== '') {
                $value = strtoupper($value);
                $allowed = $field['options'] ?? ['OK', 'NG', 'NA'];
                if (! in_array($value, $allowed, true)) {
                    $errors["answers.{$key}.value"] = "Pilihan untuk \"{$label}\" tidak valid.";
                }
            } elseif ($type === 'choice' && $value !== '') {
                $allowed = $field['options'] ?? [];
                if ($allowed !== [] && ! in_array($value, $allowed, true)) {
                    $errors["answers.{$key}.value"] = "Pilihan untuk \"{$label}\" tidak valid.";
                }
            } elseif ($type === 'number' && $value !== '') {
                $normalizedNum = str_replace(',', '.', $value);
                if (! is_numeric($normalizedNum)) {
                    $errors["answers.{$key}.value"] = "Isian \"{$label}\" harus berupa angka.";
                } else {
                    $value = $normalizedNum;
                }
            }

            if ($strictSubmit) {
                if (! empty($field['required']) && $value === '') {
                    $errors["answers.{$key}.value"] = "Item \"{$label}\" wajib diisi sebelum dikirim.";
                }

                if ($type === 'condition' && $value === 'NG' && $note === '') {
                    $errors["answers.{$key}.note"] = "Catatan wajib diisi untuk temuan NG pada \"{$label}\".";
                }

                $photoRule = $field['photo_rule'] ?? 'optional';
                $hasPhoto = ! empty($existingPhotos[$key]) || ! empty($uploadedPhotos[$key]);
                if ($photoRule === 'required' && ! $hasPhoto) {
                    $errors["photos.{$key}"] = "Foto bukti wajib diunggah untuk item \"{$label}\".";
                } elseif ($photoRule === 'required_on_ng' && $type === 'condition' && $value === 'NG' && ! $hasPhoto) {
                    $errors["photos.{$key}"] = "Foto bukti wajib diunggah untuk temuan NG pada \"{$label}\".";
                }
            }

            $cleanAnswers[$key] = [
                'value' => $value,
                'note' => $note,
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $cleanAnswers;
    }

    private static function uniqueKey(string $preferred, string $fallbackText, int $position, array &$usedKeys): string
    {
        $base = $preferred !== ''
            ? Str::slug($preferred, '_')
            : Str::slug(Str::limit($fallbackText, 48, ''), '_');

        if ($base === '') {
            $base = 'item_'.$position;
        }

        $candidate = $base;
        $suffix = 2;
        while (isset($usedKeys[$candidate])) {
            $candidate = $base.'_'.$suffix++;
        }
        $usedKeys[$candidate] = true;

        return $candidate;
    }
}
