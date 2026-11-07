<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockSnapshot extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['day' => 'date', 'balance' => 'float'];
}
