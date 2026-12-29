<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Machine extends Model
{
    protected $table = 'mstrs_machines';

    protected $casts = [
        'branch_id' => 'integer',
        'department_id' => 'integer',
        'location_id' => 'integer',
        'active' => 'boolean',
        'manufacture_year' => 'integer',
        'received_date' => 'date',
        'operational_date' => 'date',
        'power_kw' => 'decimal:2',
        'power_hp' => 'decimal:2',
        'condition_percentage' => 'integer',
        'quantity' => 'integer',
    ];

    protected $guarded = ['id'];

    protected static function booted()
    {
        static::creating(function ($machine) {
            if (empty($machine->qr_value) && ! empty($machine->name) && ! empty($machine->code)) {
                $machine->qr_value = static::formatQrValue($machine->name, $machine->code, $machine->form_name);
            }
        });
    }

    public static function formatQrValue(string $namaMesin, string $noMesin, ?string $formName = null): string
    {
        $seg3 = (! empty($formName) && trim($formName) !== '') ? trim($formName) : '...';

        return trim($namaMesin) . ' / ' . trim($noMesin) . ' / ' . $seg3;
    }

    public function getQrSvg(int $size = 200): string
    {
        $renderer = new \BaconQrCode\Renderer\ImageRenderer(
            new \BaconQrCode\Renderer\RendererStyle\RendererStyle($size, 1),
            new \BaconQrCode\Renderer\Image\SvgImageBackEnd()
        );
        $writer = new \BaconQrCode\Writer($renderer);

        return $writer->writeString($this->qr_value);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function location()
    {
        return $this->belongsTo(Location::class);
    }

    public function components()
    {
        return $this->hasMany(Component::class);
    }

    public function schedules()
    {
        return $this->hasMany(MaintenanceSchedule::class);
    }

    public function inspections()
    {
        return $this->hasMany(Inspection::class);
    }

    public function repairRequests()
    {
        return $this->hasMany(RepairRequest::class);
    }

    public function pmForms()
    {
        return $this->belongsToMany(PmForm::class, 'mstrs_pm_form_machines', 'machine_id', 'pm_form_id')
            ->withPivot(['default_period', 'active'])
            ->withTimestamps();
    }

    public function pmReports()
    {
        return $this->hasMany(PmReport::class, 'machine_id');
    }

    public function standbys()
    {
        return $this->hasMany(MachineStandby::class)->latest('started_on')->latest('id');
    }

    public function activeStandby()
    {
        return $this->hasOne(MachineStandby::class)
            ->where('verification_status', '!=', MachineStandby::STATUS_CANCELLED)
            ->whereNull('ended_on')
            ->latest('started_on')
            ->latest('id');
    }

    public function isStandbyOn(?Carbon $date = null): bool
    {
        $target = ($date ? $date->copy() : today())->startOfDay();

        if ($this->relationLoaded('standbys')) {
            return $this->standbys->contains(fn (MachineStandby $s) => $s->coversDate($target));
        }

        if ($this->relationLoaded('activeStandby')) {
            if ($this->activeStandby && $this->activeStandby->coversDate($target)) {
                return true;
            }
            if ($target->isToday()) {
                return false;
            }
        }

        return $this->standbys()->activeOn($target)->exists();
    }
}
