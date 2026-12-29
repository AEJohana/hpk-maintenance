<?php

namespace App\Models;

use App\Services\PmFormSchema;
use Illuminate\Database\Eloquent\Model;

class PmForm extends Model
{
    protected $table = 'mstrs_pm_forms';

    protected $guarded = ['id'];

    protected $casts = [
        'branch_id' => 'integer',
        'supported_periods' => 'array',
        'schema' => 'array',
        'active' => 'boolean',
    ];

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function machines()
    {
        return $this->belongsToMany(Machine::class, 'mstrs_pm_form_machines', 'pm_form_id', 'machine_id')
            ->withPivot(['default_period', 'active'])
            ->withTimestamps();
    }

    public function excelTemplates()
    {
        return $this->hasMany(PmExcelTemplate::class, 'pm_form_id');
    }

    public function activeExcelTemplates()
    {
        return $this->hasMany(PmExcelTemplate::class, 'pm_form_id')->where('active', true);
    }

    public function reports()
    {
        return $this->hasMany(PmReport::class, 'pm_form_id');
    }

    public function normalizedSchema(): array
    {
        return PmFormSchema::normalize($this->schema ?? []);
    }

    public function fieldsForPeriod(?string $period): array
    {
        return PmFormSchema::fieldsForPeriod($this->schema ?? [], $period);
    }

    public function supportedPeriodsList(): array
    {
        $configured = array_keys(config('pm.periods', []));
        $raw = is_array($this->supported_periods) ? $this->supported_periods : [];
        $valid = array_values(array_intersect($configured, $raw));

        return $valid !== [] ? $valid : $configured;
    }
}
