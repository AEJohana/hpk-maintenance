<?php

namespace App\Models;

use App\Services\ChecklistSchema;
use Illuminate\Database\Eloquent\Model;

class Checklist extends Model
{
    protected $table = 'mstrs_checklists';

    protected $casts = ['branch_id' => 'integer', 'items' => 'array', 'active' => 'boolean'];

    protected $guarded = ['id'];

    public function schedules()
    {
        return $this->hasMany(MaintenanceSchedule::class);
    }

    public function dailySchedules()
    {
        return $this->hasMany(MaintenanceSchedule::class)->where('period', 'daily');
    }

    public function normalizedItems(): array
    {
        return ChecklistSchema::normalize($this->items ?? []);
    }

    public function flatItems(): array
    {
        return ChecklistSchema::flatten($this->items ?? []);
    }

    public function structuredItems(): array
    {
        return ChecklistSchema::structured($this->items ?? []);
    }

    public function effectiveDocumentCode(): string
    {
        return trim((string) ($this->document_code ?: ChecklistSchema::DEFAULT_DOCUMENT_CODE));
    }
}
