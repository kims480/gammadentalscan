<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Payment extends Model
{
    use SoftDeletes, \App\Models\Concerns\BelongsToBranch;

    public $branchScoped = false;

    /** A payment belongs to the branch of the request it pays for. */
    protected function branchForNew(): ?int
    {
        $b = ScanRequests::withoutGlobalScopes()->whereKey($this->scan_request_id)->value('branch_id');
        return $b ? (int) $b : \App\Branches\BranchContext::effective();
    }

    const METHODS = ['cash', 'card', 'transfer', 'wallet'];

    protected $fillable = ['scan_request_id', 'amount', 'method', 'paid_on', 'note', 'created_by'];

    protected $casts = ['amount' => 'float'];
}
