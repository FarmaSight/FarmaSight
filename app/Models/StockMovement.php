<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    public const TYPE_LABEL = [
        'receipt' => 'Penerimaan', 'dispense' => 'Pemakaian', 'adjustment' => 'Penyesuaian', 'writeoff' => 'Hapus buku',
    ];

    protected $guarded = [];

    protected $casts = [
        'quantity' => 'float', 'balance_after' => 'float', 'occurred_on' => 'date', 'voided_at' => 'datetime',
    ];

    public function drug(): BelongsTo
    {
        return $this->belongsTo(Drug::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(DrugBatch::class, 'batch_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
