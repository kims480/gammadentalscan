<?php

namespace App\Support;

use App\Models\Doctors;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * PNT-00000001 (patients) and DCTR-00000001 (doctors): the primary keys of those two tables.
 *
 * Every database hands out numbers from its own block, so two branches that are offline at the same time cannot
 * give the same number to two people: the online server uses 00000001 and up, a clinic PC uses its branch's block
 * (block 10 = 10000001 and up). A clinic whose branch has no block yet uses block 99; the sync settles any clash.
 */
class PublicCode
{
    const PREFIX = ['patients' => 'PNT-', 'doctors' => 'DCTR-'];
    const DIGITS = 8;
    const BLOCK = 1000000;      // numbers per block
    const FIRST_CLINIC = 10;    // blocks 0-9 (ten million numbers) belong to the online server
    const LAST_BLOCK = 99;

    public static function format(string $table, int $n): string
    {
        return self::PREFIX[$table] . str_pad((string) $n, self::DIGITS, '0', STR_PAD_LEFT);
    }

    public static function number(string $code): int
    {
        return (int) substr($code, strrpos($code, '-') + 1);
    }

    /** 'patients' | 'doctors' when the value looks like one of our IDs, else null. */
    public static function tableOf($value): ?string
    {
        if (!is_string($value) || !preg_match('/^(PNT|DCTR)-\d{' . self::DIGITS . '}$/i', trim($value), $m)) return null;
        return strtoupper($m[1]) === 'PNT' ? 'patients' : 'doctors';
    }

    /** The row's key when that ID exists, else null. For a doctor, $asUser gives users.id, the login requests point at. */
    public static function resolve(string $value, bool $asUser = false)
    {
        $table = self::tableOf($value);
        if (!$table) return null;
        $id = DB::table($table)->where('id', strtoupper(trim($value)))->value($table === 'doctors' && $asUser ? 'user_id' : 'id');
        return $id ?: null;
    }

    /** table => column, for every column holding one of these IDs (the sync config lists the synced ones). */
    public static function children(string $table): array
    {
        $out = $table === 'doctors' ? ['doctor_profiles' => 'doctor_id'] : [];
        foreach (config('sync.tables') as $child => $def) {
            foreach ($def['fks'] as $col => $parent) {
                if ($parent === $table) $out[$child] = $col;
            }
        }
        return $out;
    }

    /** [first, last] number this database may hand out. */
    public static function range(?string $connection = null): array
    {
        if (!config('sync.enabled') || config('sync.role') !== 'clinic') {
            return [1, self::FIRST_CLINIC * self::BLOCK - 1];
        }
        $block = config('sync.branch')
            ? DB::connection($connection)->table('branches')->where('code', strtoupper((string) config('sync.branch')))->value('number_block')
            : null;
        $block = (int) ($block ?: self::LAST_BLOCK);
        return [$block * self::BLOCK + 1, ($block + 1) * self::BLOCK - 1];
    }

    /** The next free ID. The counter row is locked, so two people saving at once get two numbers. */
    public static function next(string $table, ?string $connection = null): string
    {
        $db = DB::connection($connection);
        [$from, $to] = self::range($connection);
        return $db->transaction(function () use ($db, $table, $from, $to) {
            $key = $table . ':' . $from;
            $db->table('id_counters')->insertOrIgnore(['k' => $key, 'last' => 0]);
            $last = (int) $db->table('id_counters')->where('k', $key)->lockForUpdate()->value('last');
            // IDs that arrived by sync or a restored backup count too; the fixed width makes text order = number order
            $max = $db->table($table)->whereBetween('id', [self::format($table, $from), self::format($table, $to)])->max('id');
            $n = max($last, $from - 1, $max ? self::number($max) : 0) + 1;
            if ($n > $to) throw new \RuntimeException("No free $table numbers are left in this block.");
            $db->table('id_counters')->where('k', $key)->update(['last' => $n]);
            return self::format($table, $n);
        });
    }

    /** A clinic branch's own block, handed out online when the branch is created. */
    public static function nextBlock(): int
    {
        $n = max(self::FIRST_CLINIC - 1, (int) DB::table('branches')->max('number_block')) + 1;
        if ($n >= self::LAST_BLOCK) throw new \RuntimeException('No free number blocks are left for a new branch.');
        return $n;
    }

    /** users.id => DCTR code, for lists of requests that only know the user behind the doctor. */
    public static function doctorCodes($userIds): array
    {
        $ids = collect($userIds)->filter()->unique()->values()->all();
        if (!$ids) return [];
        return DB::table('doctors')->whereIn('user_id', $ids)->orderByDesc('id')->pluck('id', 'user_id')->all();
    }

    /** Every person with the DOCTOR role has a doctors row, and so an ID. */
    public static function ensureDoctor(User $user): ?Doctors
    {
        if (!$user->hasRole('DOCTOR')) return null;
        $row = Doctors::withoutGlobalScope('active')->where('user_id', $user->id)->first();
        return $row ?: Doctors::withoutGlobalScope('active')->create(['user_id' => $user->id, 'name' => $user->name, 'active' => 1]);
    }
}
