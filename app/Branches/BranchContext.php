<?php

namespace App\Branches;

use App\Models\Branch;

/**
 * Which branch the current request works in.
 *
 *  - SUPER_ADMIN / DEVELOPER, and ADMIN of the main branch: see every branch. They may narrow to one
 *    with the X-Branch header (a branch id); without it they see all.
 *  - Other staff (ADMIN, CASHIER, RADIOLOGIST of a branch): always their own branch.
 *  - Referring doctors and other users: not limited by branch (their own requests are limited already).
 *  - No signed-in user (console, public screens): not limited.
 */
class BranchContext
{
    private const STAFF = ['ADMIN', 'CASHIER', 'RADIOLOGIST'];
    private const OWNERS = ['SUPER_ADMIN', 'DEVELOPER'];

    public static function mainId(): ?int
    {
        static $id = false;
        if ($id === false) {
            $id = Branch::where('is_main', true)->value('id');
            $id = $id ? (int) $id : null;
        }
        return $id;
    }

    public static function user()
    {
        return auth('sanctum')->user() ?: auth()->user();
    }

    public static function seesAll($user = null): bool
    {
        $user = $user ?: self::user();
        if (!$user) return false;
        if ($user->hasAnyRole(self::OWNERS)) return true;
        return $user->hasRole('ADMIN') && (!$user->branch_id || (int) $user->branch_id === self::mainId());
    }

    /** Branch id the query must be limited to, or null for "no limit". */
    public static function current(): ?int
    {
        $user = self::user();
        if (!$user) return null;
        if (self::seesAll($user)) {
            $h = request()->header('X-Branch');
            return $h !== null && ctype_digit((string) $h) && Branch::whereKey((int) $h)->exists() ? (int) $h : null;
        }
        if ($user->hasAnyRole(self::STAFF)) return (int) ($user->branch_id ?: self::mainId());
        return null;
    }

    /** A concrete branch for things that cannot be "all": new records, rooms, the waiting-room screen. */
    public static function effective(): ?int
    {
        $user = self::user();
        return self::current() ?: ($user && $user->branch_id ? (int) $user->branch_id : self::mainId());
    }
}
