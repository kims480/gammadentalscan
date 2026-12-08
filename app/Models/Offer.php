<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Offer extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['doctor_ids' => 'array', 'patient_ids' => 'array', 'categories' => 'array', 'on_website' => 'boolean', 'starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'notified_at' => 'datetime'];

    /** Running today. */
    public function scopeCurrent($q)
    {
        $today = now(config('app.clinic_timezone'))->toDateString();
        return $q->whereDate('starts_on', '<=', $today)->whereDate('ends_on', '>=', $today);
    }
}
