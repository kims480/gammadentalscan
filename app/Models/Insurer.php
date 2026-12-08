<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Insurer extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'discount_percent' => 'float', 'patient_value' => 'float', 'patient_max' => 'float',
        'excluded_categories' => 'array', 'credit_days' => 'integer', 'active' => 'boolean',
    ];

    /** The part of the contract that changes the amounts; copied onto each invoice. */
    public function rules(): array
    {
        return [
            'discount_percent' => (float) $this->discount_percent,
            'patient_type' => $this->patient_type,
            'patient_value' => (float) $this->patient_value,
            'patient_max' => $this->patient_max,
            'excluded_categories' => $this->excluded_categories ?: [],
        ];
    }
}
