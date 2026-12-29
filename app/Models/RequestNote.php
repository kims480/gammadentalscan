<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RequestNote extends Model
{
    protected $table = 'request_notes';

    protected $fillable = ['scan_request_id', 'user_id', 'status_id', 'body', 'is_internal'];

    protected $casts = ['is_internal' => 'boolean'];

    public function author()
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed(); // a deleted account keeps its name on records
    }

    public function request()
    {
        return $this->belongsTo(ScanRequests::class, 'scan_request_id');
    }
}
