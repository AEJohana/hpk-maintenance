<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Location extends Model
{
    protected $table = 'mstrs_locations';

    protected $casts = ['branch_id' => 'integer', 'active' => 'boolean'];

    protected $guarded = ['id'];

    public function users()
    {
        return $this->belongsToMany(User::class, 'mstrs_user_locations', 'location_id', 'user_id')
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    public function machines()
    {
        return $this->hasMany(Machine::class, 'location_id');
    }
}
