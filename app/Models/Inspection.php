<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Inspection extends Model
{
    protected $table = 'trnks_inspections';

    protected $guarded = ['id'];

    protected $casts = [
        'inspection_date' => 'date',
        'snapshot' => 'array',
        'answers' => 'array',
        'photos' => 'array',
        'completion_photo_taken_at' => 'datetime',
        'submitted_at' => 'datetime',
        'verified_at' => 'datetime',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function submitter()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function machine()
    {
        return $this->belongsTo(Machine::class);
    }

    public function location()
    {
        return $this->belongsTo(Location::class, 'location_id');
    }

    public function ownerLocation()
    {
        return $this->belongsTo(Location::class, 'owner_location_id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function ownerDepartment()
    {
        return $this->belongsTo(Department::class, 'owner_department_id');
    }

    public function hasNg(): bool
    {
        return collect($this->answers ?? [])->contains(fn ($a) => ($a['value'] ?? null) === 'NG');
    }
}
