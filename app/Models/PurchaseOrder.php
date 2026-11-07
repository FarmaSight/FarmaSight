<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrder extends Model
{
    public const STATUS_LABEL = ['ordered' => 'Dipesan', 'received' => 'Diterima', 'cancelled' => 'Dibatalkan'];

    protected $guarded = [];

    protected $casts = [
        'quantity' => 'float', 'quantity_received' => 'float', 'ordered_on' => 'date', 'expected_on' => 'date',
    ];

    public function drug(): BelongsTo
    {
        return $this->belongsTo(Drug::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
