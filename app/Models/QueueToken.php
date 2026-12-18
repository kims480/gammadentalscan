<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QueueToken extends Model
{
    use \App\Models\Concerns\BelongsToBranch;

    const STATUSES = ['waiting', 'called', 'serving', 'done', 'no_show', 'cancelled'];

    protected $guarded = ['id'];
    protected $casts = [
        'day' => 'date:Y-m-d', 'scheduled_at' => 'datetime:Y-m-d H:i', 'priority' => 'boolean', 'number' => 'integer',
        'called_at' => 'datetime', 'finished_at' => 'datetime', 'notified_at' => 'datetime', 'serving_at' => 'datetime',
        'attempts' => 'integer',
    ];
    protected $appends = ['code'];

    /** What is printed and called out, e.g. A007. */
    public function getCodeAttribute(): string
    {
        return ($this->priority ? 'P' : 'A') . str_pad((string) $this->number, 3, '0', STR_PAD_LEFT);
    }
}
