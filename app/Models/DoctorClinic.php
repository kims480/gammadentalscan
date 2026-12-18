<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DoctorClinic extends Model
{
    protected $table = 'doctor_clinics';

    protected $fillable = ['doctor_id', 'name', 'address', 'phone', 'notes', 'is_primary'];

    protected $casts = ['is_primary' => 'boolean'];

    public function doctor()
    {
        return $this->belongsTo(Doctors::class, 'doctor_id');
    }
}
