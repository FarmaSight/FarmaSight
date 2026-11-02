<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WeatherForecast extends Model
{
    protected $guarded = [];

    protected $casts = ['summary' => 'array', 'raw' => 'array', 'fetched_at' => 'datetime'];
}
