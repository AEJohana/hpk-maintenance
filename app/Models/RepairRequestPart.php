<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RepairRequestPart extends Model
{
    protected $table = 'trnks_repair_request_parts';

    protected $guarded = ['id'];

    protected $casts = [
        'repair_request_id' => 'integer',
        'component_id' => 'integer',
        'quantity' => 'decimal:2',
        'sort_order' => 'integer',
    ];

    public function repairRequest()
    {
        return $this->belongsTo(RepairRequest::class);
    }

    public function component()
    {
        return $this->belongsTo(Component::class);
    }
}
