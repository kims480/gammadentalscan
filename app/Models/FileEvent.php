<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line of the file activity log (see App\Services\FileLog). Append-only: rows are never edited. */
class FileEvent extends Model
{
    use Concerns\BelongsToBranch;

    public $timestamps = false;
    protected $guarded = ['id'];
    protected $casts = ['created_at' => 'datetime', 'size' => 'integer'];

    protected function branchForNew(): ?int
    {
        if ($this->request_id) {
            $b = ScanRequests::withoutGlobalScopes()->whereKey($this->request_id)->value('branch_id');
            if ($b) return (int) $b;
        }
        return null;
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed(); // a deleted account keeps its name on records
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }
}
