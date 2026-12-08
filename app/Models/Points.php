<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line of the loyalty points ledger. */
class Points extends Model
{
    protected $table = 'points';
    protected $guarded = ['id'];
    protected $casts = ['amount' => 'integer'];
}
