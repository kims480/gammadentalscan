<?php

namespace App\Models\Concerns;

use App\Branches\BranchContext;
use Illuminate\Database\Eloquent\Builder;

/** Limits queries to the signed-in staff member's branch and stamps new rows with a branch. */
trait BelongsToBranch
{
    protected static function bootBelongsToBranch()
    {
        static::addGlobalScope('branch', function (Builder $q) {
            // Money rows are stamped with a branch but looked up per request; reports filter with forBranch().
            if (($q->getModel()->branchScoped ?? true) === false) return;
            $b = BranchContext::current();
            if ($b) $q->where($q->getModel()->getTable() . '.branch_id', $b);
        });
        static::creating(function ($m) {
            if (!$m->branch_id) $m->branch_id = $m->branchForNew();
        });
    }

    /** Explicit limit to the signed-in staff member's branch, for models that are not globally scoped. */
    public function scopeForBranch(Builder $q)
    {
        $b = BranchContext::current();
        return $b ? $q->where($q->getModel()->getTable() . '.branch_id', $b) : $q;
    }

    protected function branchForNew(): ?int
    {
        return BranchContext::effective();
    }
}
