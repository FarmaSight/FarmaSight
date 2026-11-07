<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DrugBatch extends Model
{
    protected $guarded = [];

    protected $casts = [
        'expiry_date' => 'date', 'received_on' => 'date', 'qty_received' => 'float', 'qty_remaining' => 'float',
    ];

    public function drug(): BelongsTo
    {
        return $this->belongsTo(Drug::class);
    }
}
