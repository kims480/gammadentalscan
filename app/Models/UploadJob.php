<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * One transfer "leg" of a result file: a browser upload to a destination, or a clinic PC push to a cloud copy.
 * Rows are synced between the clinic and the cloud (state changes only); live progress is in upload_progress.
 */
class UploadJob extends Model
{
    use Concerns\BelongsToBranch;

    const STATUSES = ['queued', 'waiting_network', 'uploading', 'completed', 'failed', 'canceled'];
    const ACTIVE = ['queued', 'waiting_network', 'uploading'];
    const DESTINATIONS = ['clinic', 'gdrive', 's3', 'server', 'onprem'];

    protected $guarded = ['id', 'uuid'];
    protected $casts = [
        'size' => 'integer', 'bytes_done' => 'integer', 'percent' => 'integer', 'attempts' => 'integer',
        'started_at' => 'datetime', 'finished_at' => 'datetime', 'next_attempt_at' => 'datetime',
    ];

    protected static function booted()
    {
        // the MySQL trigger does the same; this keeps other databases (tests) working too
        static::creating(function (self $m) {
            if (!$m->uuid) $m->uuid = (string) Str::uuid();
        });
    }

    /** A job takes its branch from its request, not from whoever happens to be signed in. */
    protected function branchForNew(): ?int
    {
        if ($this->scan_request_id) {
            $b = ScanRequests::withoutGlobalScopes()->whereKey($this->scan_request_id)->value('branch_id');
            if ($b) return (int) $b;
        }
        return \App\Branches\BranchContext::effective();
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }

    public function scanRequest()
    {
        return $this->belongsTo(ScanRequests::class, 'scan_request_id');
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed(); // a deleted account keeps its name on records
    }
}
