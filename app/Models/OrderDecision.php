<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderDecision extends Model
{
    public const LABEL = ['approved' => 'Disetujui', 'adjusted' => 'Diubah', 'dismissed' => 'Diabaikan'];

    protected $guarded = [];

    protected $casts = ['suggested_quantity' => 'float', 'final_quantity' => 'float'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
