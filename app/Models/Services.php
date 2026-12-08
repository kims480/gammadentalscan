<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Services extends Model
{
    protected $table = 'services';
    protected $guarded = ['id'];
    protected $casts = ['price' => 'float', 'available' => 'boolean', 'on_website' => 'boolean', 'show_price' => 'boolean'];
}
