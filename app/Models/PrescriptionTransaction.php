<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrescriptionTransaction extends Model
{
    protected $guarded = [];

    protected $casts = ['items' => 'array', 'occurred_on' => 'date'];
}
