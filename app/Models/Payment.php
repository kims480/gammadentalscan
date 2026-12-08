<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Payment extends Model
{
    use SoftDeletes;

    const METHODS = ['cash', 'card', 'transfer', 'wallet', 'insurance'];

    protected $fillable = ['scan_request_id', 'amount', 'method', 'paid_on', 'note', 'created_by'];

    protected $casts = ['amount' => 'float'];
}
