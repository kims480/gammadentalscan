<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['is_main' => 'boolean', 'active' => 'boolean'];

    public function getRoomListAttribute(): array
    {
        $list = json_decode((string) $this->rooms, true);
        return is_array($list) ? array_values(array_filter(array_map('strval', $list))) : [];
    }
}
