<?php

namespace App\Services;

use Illuminate\Support\Str;

class ChecklistSchema
{
    public const DEFAULT_DOCUMENT_CODE = 'MTC-Fo-001, Ver 1.3 / 14-01-2014 (1/1)';

    /**
     * Normalize checklist items (both legacy flat items and rich single/grouped items)
     * into a consistent structure while keeping backward-compatible `label` fields.
     */
    public static function normalize(array $items): array
    {
        $normalized = [];
        $usedKeys = [];

        foreach (array_values($items) as $index => $raw) {
            if (! is_array($raw)) {
                continue;
            }

            $title = trim((string) ($raw['title'] ?? $raw['label'] ?? ''));
            if ($title === '') {
                continue;
            }

            $isGroup = filter_var($raw['is_group'] ?? false, FILTER_VALIDATE_BOOLEAN)
                || (! empty($raw['children']) && is_array($raw['children']));

            $key = self::uniqueKey(
                trim((string) ($raw['key'] ?? '')),
                $title,
                $index + 1,
                $usedKeys
            );

            if ($isGroup) {
                $children = [];
                foreach (array_values($raw['children'] ?? []) as $childIndex => $rawChild) {
                    if (! is_array($rawChild)) {
                        continue;
                    }
                    $childTitle = trim((string) ($rawChild['title'] ?? $rawChild['label'] ?? $rawChild['standard'] ?? ''));
                    if ($childTitle === '') {
                        continue;
                    }
                    $childStandard = trim((string) ($rawChild['standard'] ?? ''));
                    if ($childStandard === $childTitle) {
                        $childStandard = '';
                    }
                    $childType = ($rawChild['type'] ?? 'condition') === 'number' ? 'number' : 'condition';
                    $rawChildPhoto = $rawChild['photo_rule'] ?? 'optional';
                    $childPhotoRule = in_array($rawChildPhoto, ['optional', 'required_on_ng', 'required'], true)
                        ? $rawChildPhoto
                        : 'optional';

                    $childKey = self::uniqueKey(
                        trim((string) ($rawChild['key'] ?? '')),
                        $key.'_'.$childTitle,
                        $childIndex + 1,
                        $usedKeys
                    );

                    $children[] = [
                        'key' => $childKey,
                        'title' => $childTitle,
                        'label' => $childTitle,
                        'standard' => $childStandard,
                        'type' => $childType,
                        'allow_na' => filter_var($rawChild['allow_na'] ?? false, FILTER_VALIDATE_BOOLEAN),
                        'unit' => $childType === 'number' ? trim((string) ($rawChild['unit'] ?? '')) : '',
                        'photo_rule' => $childPhotoRule,
                    ];
                }

                if ($children === []) {
                    continue;
                }

                $normalized[] = [
                    'key' => $key,
                    'is_group' => true,
                    'title' => $title,
                    'label' => $title,
                    'children' => $children,
                ];

                continue;
            }

            $type = ($raw['type'] ?? 'condition') === 'number' ? 'number' : 'condition';
            $rawPhoto = $raw['photo_rule'] ?? 'optional';
            $photoRule = in_array($rawPhoto, ['optional', 'required_on_ng', 'required'], true)
                ? $rawPhoto
                : 'optional';

            $normalized[] = [
                'key' => $key,
                'is_group' => false,
                'title' => $title,
                'label' => $title,
                'standard' => trim((string) ($raw['standard'] ?? '')),
                'type' => $type,
                'allow_na' => filter_var($raw['allow_na'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'unit' => $type === 'number' ? trim((string) ($raw['unit'] ?? '')) : '',
                'photo_rule' => $photoRule,
            ];
        }

        return $normalized;
    }

    /**
     * Flatten normalized items into sequential 0-based checkable rows.
     * Single items produce 1 entry; grouped items produce 1 entry per child.
     */
    public static function flatten(array $items): array
    {
        $normalized = self::normalize($items);
        $flat = [];
        $flatIndex = 0;

        foreach ($normalized as $groupIdx => $item) {
            $number = $groupIdx + 1;
            if (! empty($item['is_group'])) {
                foreach ($item['children'] as $childIdx => $child) {
                    $flat[] = [
                        'index' => $flatIndex++,
                        'number' => $number,
                        'sub_index' => $childIdx + 1,
                        'is_child' => true,
                        'group_key' => $item['key'],
                        'group_title' => $item['title'],
                        'key' => $child['key'],
                        'title' => $child['title'],
                        'label' => $child['label'],
                        'standard' => $child['standard'] ?? '',
                        'type' => $child['type'] ?? 'condition',
                        'allow_na' => (bool) ($child['allow_na'] ?? false),
                        'unit' => $child['unit'] ?? '',
                        'photo_rule' => $child['photo_rule'] ?? 'optional',
                    ];
                }
            } else {
                $flat[] = [
                    'index' => $flatIndex++,
                    'number' => $number,
                    'sub_index' => null,
                    'is_child' => false,
                    'group_key' => null,
                    'group_title' => null,
                    'key' => $item['key'],
                    'title' => $item['title'],
                    'label' => $item['label'],
                    'standard' => $item['standard'] ?? '',
                    'type' => $item['type'] ?? 'condition',
                    'allow_na' => (bool) ($item['allow_na'] ?? false),
                    'unit' => $item['unit'] ?? '',
                    'photo_rule' => $item['photo_rule'] ?? 'optional',
                ];
            }
        }

        return $flat;
    }

    /**
     * Build numbered display entries with attached sequential flat indices
     * so forms and MTC-Fo-001 tables render cleanly by No. 1..N.
     */
    public static function structured(array $items): array
    {
        $normalized = self::normalize($items);
        $result = [];
        $flatIndex = 0;

        foreach ($normalized as $idx => $item) {
            $number = $idx + 1;
            if (! empty($item['is_group'])) {
                $children = [];
                foreach ($item['children'] as $child) {
                    $children[] = $child + ['index' => $flatIndex++];
                }
                $result[] = [
                    'number' => $number,
                    'key' => $item['key'],
                    'is_group' => true,
                    'title' => $item['title'],
                    'children' => $children,
                ];
            } else {
                $result[] = $item + [
                    'number' => $number,
                    'index' => $flatIndex++,
                ];
            }
        }

        return $result;
    }

    public static function countCheckable(array $items): int
    {
        return count(self::flatten($items));
    }

    public static function hasAllowNa(array $items): bool
    {
        foreach (self::flatten($items) as $row) {
            if (! empty($row['allow_na'])) {
                return true;
            }
        }

        return false;
    }

    public static function formatSymbol(?string $value, string $type = 'condition', string $unit = ''): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if ($type === 'condition') {
            return match (strtoupper($value)) {
                'OK' => 'V',
                'NG' => 'X',
                'NA' => 'NA',
                default => $value,
            };
        }

        return trim($value.($unit !== '' ? ' '.$unit : ''));
    }

    public static function standardCleanlinessBlock(): array
    {
        return [
            'key' => 'kebersihan_mesin_dan_area',
            'is_group' => true,
            'title' => 'Kebersihan Mesin dan Area sekitarnya',
            'label' => 'Kebersihan Mesin dan Area sekitarnya',
            'children' => [
                [
                    'key' => 'kebersihan_chip_debu_beram',
                    'title' => 'Bersih dari chip, debu, beram',
                    'label' => 'Bersih dari chip, debu, beram',
                    'standard' => '',
                    'type' => 'condition',
                    'allow_na' => false,
                    'unit' => '',
                    'photo_rule' => 'optional',
                ],
                [
                    'key' => 'kebersihan_sarang_laba_laba',
                    'title' => 'Bersih dari sarang laba-laba',
                    'label' => 'Bersih dari sarang laba-laba',
                    'standard' => '',
                    'type' => 'condition',
                    'allow_na' => false,
                    'unit' => '',
                    'photo_rule' => 'optional',
                ],
                [
                    'key' => 'kebersihan_genangan_oli',
                    'title' => 'Bersih dari genangan oli (di lantai)',
                    'label' => 'Bersih dari genangan oli (di lantai)',
                    'standard' => '',
                    'type' => 'condition',
                    'allow_na' => false,
                    'unit' => '',
                    'photo_rule' => 'optional',
                ],
            ],
        ];
    }

    private static function uniqueKey(string $preferred, string $fallbackText, int $position, array &$usedKeys): string
    {
        $base = $preferred !== '' ? Str::slug($preferred, '_') : Str::slug(Str::limit($fallbackText, 48, ''), '_');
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
