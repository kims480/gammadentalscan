<?php

namespace App\Sync;

use Illuminate\Support\Facades\DB;

/**
 * A clinic PC serves one branch (SYNC_BRANCH). These rules decide which rows it receives and may change.
 * Rows that belong to no branch (patients, doctors, prices, staff...) are shared by every branch.
 */
class BranchScope
{
    /** Branch id for a code on the given database, or null when sync is not limited to a branch. */
    public static function idForCode($db, ?string $code): ?int
    {
        if (!$code) return null;
        $id = $db->table('branches')->where('code', strtoupper($code))->value('id');
        return $id ? (int) $id : null;
    }

    /** The branch a row (with plain ids, not uuids) belongs to, or null when it is shared. */
    public static function rowBranch($db, string $tbl, array $row): ?int
    {
        $rule = config("sync.branch_scope.$tbl");
        if ($rule === 'self') {
            return !empty($row['branch_id']) ? (int) $row['branch_id'] : null;
        }
        if (is_array($rule)) {
            $pid = $row[$rule[0]] ?? null;
            if (!$pid) return null;
            $b = $db->table($rule[1])->where('id', $pid)->value('branch_id');
            return $b ? (int) $b : null;
        }
        return null;
    }

    public static function inScope($db, string $tbl, array $row, int $scope, bool $moved = false): bool
    {
        $rule = config("sync.branch_scope.$tbl");
        if ($rule === 'transfer') {
            return (int) ($row['from_branch_id'] ?? 0) === $scope || (int) ($row['to_branch_id'] ?? 0) === $scope;
        }
        $b = self::rowBranch($db, $tbl, $row);
        if ($b === null || $b === $scope) return true;
        // it moved to another branch: the branch it came from hears about the move itself, not what happens next
        if (!$moved) return false;
        if ($tbl === 'scan_requests' && !empty($row['id'])) {
            return $db->table('branch_transfers')->where('from_branch_id', $scope)->where('scan_request_id', $row['id'])->exists();
        }
        if ($tbl === 'queue_tokens' && !empty($row['id'])) {
            return $db->table('branch_transfers')->where('from_branch_id', $scope)->where(function ($q) use ($row) {
                $q->where('queue_token_id', $row['id']);
                if (!empty($row['request_id'])) $q->orWhere('scan_request_id', $row['request_id']);
            })->exists();
        }
        return false;
    }

    /** Request-linked tables: after a transfer they must reach the branch that now owns the request. */
    public static function relogRequest(int $requestId): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('sync_changes')) return;
        foreach (config('sync.branch_scope') as $tbl => $rule) {
            if (!is_array($rule) || $rule[1] !== 'scan_requests') continue;
            DB::statement("INSERT INTO sync_changes (tbl, uuid, op) SELECT ?, uuid, 'upsert' FROM `$tbl` WHERE `{$rule[0]}` = ? AND uuid IS NOT NULL", [$tbl, $requestId]);
        }
        // the request and its tokens: also tell the branch they left
        DB::statement("INSERT INTO sync_changes (tbl, uuid, op) SELECT 'scan_requests', uuid, 'moved' FROM scan_requests WHERE id = ? AND uuid IS NOT NULL", [$requestId]);
        DB::statement("INSERT INTO sync_changes (tbl, uuid, op) SELECT 'queue_tokens', uuid, 'moved' FROM queue_tokens WHERE request_id = ? AND uuid IS NOT NULL", [$requestId]);
    }
}
