<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReminderSetting extends Model
{
    protected $table = 'mstrs_reminder_settings';

    protected $guarded = ['id'];

    protected $casts = [
        'branch_id' => 'integer',
        'enabled' => 'boolean',
        'repeat_minutes' => 'integer',
        'weekdays' => 'array',
        'sound_enabled' => 'boolean',
        'pm_enabled' => 'boolean',
        'pm_lead_days' => 'integer',
        'pm_repeat_minutes' => 'integer',
        'pm_sound_enabled' => 'boolean',
        'pm_notify_approval' => 'boolean',
    ];

    public const DEFAULT_WEEKDAYS = [1, 2, 3, 4, 5, 6];

    /** @var array<string, self> */
    private static array $branchCache = [];

    protected static function booted(): void
    {
        static::saved(fn () => static::clearCache());
        static::deleted(fn () => static::clearCache());
    }

    public static function clearCache(): void
    {
        self::$branchCache = [];
    }

    public static function defaults(?int $branchId = null): array
    {
        return [
            'branch_id' => $branchId,
            'enabled' => true,
            'start_time' => '07:30',
            'end_time' => '16:00',
            'repeat_minutes' => 30,
            'weekdays' => self::DEFAULT_WEEKDAYS,
            'sound_enabled' => true,
            'title' => 'Pengingat Pemeriksaan Harian',
            'message' => null,
            'pm_enabled' => true,
            'pm_lead_days' => 7,
            'pm_repeat_minutes' => 60,
            'pm_sound_enabled' => true,
            'pm_notify_approval' => true,
        ];
    }

    public static function forBranch(?int $branchId = null): self
    {
        $connId = spl_object_id(static::resolveConnection()->getPdo());
        $cacheKey = $connId.':'.($branchId ?? 'global');
        if (isset(self::$branchCache[$cacheKey])) {
            return self::$branchCache[$cacheKey];
        }

        $record = null;
        if ($branchId !== null) {
            $record = static::where('branch_id', $branchId)->first();
        }
        if (! $record) {
            $record = static::whereNull('branch_id')->first() ?? static::query()->orderBy('id')->first();
        }

        if ($record) {
            if (empty($record->weekdays)) {
                $record->weekdays = self::DEFAULT_WEEKDAYS;
            }

            return self::$branchCache[$cacheKey] = $record;
        }

        return self::$branchCache[$cacheKey] = new static(self::defaults($branchId));
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function activeWeekdays(): array
    {
        $days = is_array($this->weekdays) && count($this->weekdays) > 0
            ? $this->weekdays
            : self::DEFAULT_WEEKDAYS;

        return array_values(array_unique(array_map('intval', $days)));
    }
}
