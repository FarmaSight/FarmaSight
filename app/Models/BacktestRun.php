<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BacktestRun extends Model
{
    protected $guarded = [];

    protected $casts = ['result' => 'array'];
}
