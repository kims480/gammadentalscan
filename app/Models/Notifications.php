<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * In-app notification, one row per recipient user.
 * name = title, details = body, more_details = json {type, link, request_id, ...}
 */
class Notifications extends Model
{
    protected $table = 'notifications';

    protected $fillable = ['name', 'details', 'user_id', 'more_details', 'read_at'];

    protected $casts = [
        'more_details' => 'array',
        'read_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
