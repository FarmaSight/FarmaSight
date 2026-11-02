<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PredictionRun extends Model
{
    protected $guarded = [];

    protected $casts = ['result' => 'array'];
}
