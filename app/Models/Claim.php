<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Claim extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['rejected_amount' => 'float'];

    protected $appends = ['claim_no'];

    public function getClaimNoAttribute(): string
    {
        return 'CLM-' . str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function bills()
    {
        return $this->hasMany(Bill::class);
    }

    public function payments()
    {
        return $this->hasMany(ClaimPayment::class);
    }

    public function insurer()
    {
        return $this->belongsTo(Insurer::class);
    }
}
