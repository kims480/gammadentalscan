<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Bill extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['discount_percent' => 'float', 'rules' => 'array', 'claimed_amount' => 'float'];

    public function insurer()
    {
        return $this->belongsTo(Insurer::class);
    }

    public static function invoiceNo(int $requestId, $bill = null): string
    {
        return 'INV-' . str_pad((string) ($bill ? $bill->id : $requestId), 6, '0', STR_PAD_LEFT);
    }
}
