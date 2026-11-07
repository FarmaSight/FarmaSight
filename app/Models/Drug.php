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
        'active' => 'boolean',
        'is_demo' => 'boolean',
    ];

    public function usages(): HasMany
    {
        return $this->hasMany(WeeklyUsage::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(DrugBatch::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }
}
