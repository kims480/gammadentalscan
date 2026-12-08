<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Rating extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['published' => 'boolean', 'stars' => 'integer'];
}
