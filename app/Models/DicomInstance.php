<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DicomInstance extends Model
{
    protected $guarded = [];
    protected $casts = ['metadata' => 'array'];
}
