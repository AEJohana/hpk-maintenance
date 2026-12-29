<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PmExcelTemplate extends Model
{
    protected $table = 'mstrs_pm_excel_templates';

    protected $guarded = ['id'];

    protected $casts = [
        'branch_id' => 'integer',
        'pm_form_id' => 'integer',
        'version' => 'integer',
        'detected_tags' => 'array',
        'tag_validation' => 'array',
        'active' => 'boolean',
        'uploaded_by' => 'integer',
    ];

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function pmForm()
    {
        return $this->belongsTo(PmForm::class, 'pm_form_id');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function reports()
    {
        return $this->hasMany(PmReport::class, 'pm_excel_template_id');
    }

    public function periodLabel(): string
    {
        return config('pm.periods')[$this->period] ?? $this->period;
    }

    public function unmatchedTagCount(): int
    {
        return count($this->tag_validation['unmatched'] ?? []);
    }
}
