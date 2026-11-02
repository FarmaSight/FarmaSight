<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssociationRun extends Model
{
    protected $guarded = [];

    protected $casts = ['result' => 'array'];
}
