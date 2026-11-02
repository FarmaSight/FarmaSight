<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WeatherWeek extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['week_start' => 'date', 'rainfall_mm' => 'float', 'temp_c' => 'float'];
}
