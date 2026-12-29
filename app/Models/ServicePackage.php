<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Services sold together for one price. `items`: [{code}] or, for teeth, [{code: ANY_TEETH, min, max|null}]. */
class ServicePackage extends Model
{
    const ANY_TEETH = 'cbct.tooth.*';

    protected $guarded = ['id'];
    protected $casts = ['items' => 'array', 'price' => 'float', 'active' => 'boolean', 'allow_offers' => 'boolean'];
}
