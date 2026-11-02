<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Drug extends Model
{
    protected $guarded = [];

    protected $casts = [
        'stock_on_hand' => 'float',
        'on_order' => 'float',
        'lead_time_days' => 'integer',
        'review_period_days' => 'integer',
        'pack_size' => 'integer',
    ];

    public function usages(): HasMany
    {
        return $this->hasMany(WeeklyUsage::class);
    }
}
