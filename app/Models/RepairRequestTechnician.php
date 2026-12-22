<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RepairRequestTechnician extends Model
{
    protected $table = 'trnks_repair_request_technicians';

    protected $guarded = ['id'];

    protected $casts = [
        'repair_request_id' => 'integer',
        'user_id' => 'integer',
        'sort_order' => 'integer',
    ];

    public function repairRequest()
    {
        return $this->belongsTo(RepairRequest::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
