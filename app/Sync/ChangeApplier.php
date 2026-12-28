<?php

namespace App\Sync;

use App\Support\PublicCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Applies exported changes to a database. While it writes, @sync_apply silences the triggers (no echo back). */
class ChangeApplier
{
    private $db;
    private $tables;
    private $direction;
    private $branch;

    /** @param int|null $branch  a clinic serving one branch: it may only change that branch's rows (push to the cloud) */
    public function __construct($connection = null, string $direction = 'push', ?int $branch = null)
    {
        $this->branch = $branch;
        $this->db = DB::connection($connection);
        $this->tables = config('sync.tables');
        $this->direction = $direction;
    }

    /**
     * @param array $changes   from ChangeExporter
     * @param array $skip      "tbl|uuid" keys that must not be touched (local edits waiting to go up win)
     * @return array{applied:int, skipped:int, conflicts:int}
     */
    public function apply(array $changes, array $skip = []): array
    {
        $report = ['applied' => 0, 'skipped' => 0, 'conflicts' => 0];
        $this->db->statement('SET @sync_apply = 1');
        try {
            $pending = $changes;
            for ($pass = 0; $pass < 4 && $pending; $pass++) {
                $retry = [];
                foreach ($pending as $c) {
                    if (isset($skip[$c['tbl'] . '|' . $c['uuid']])) {
                        $report['skipped']++;
                        continue;
                    }
                    try {
                        $this->applyOne($c);
                        $report['applied']++;
                    } catch (MissingParent $e) {
                        $retry[] = [$c, $e->getMessage()];
                    } catch (\Throwable $e) {
                        $this->conflict($c, $e->getMessage());
                        $report['conflicts']++;
                    }
                }
                $before = count($pending);
                $pending = array_map(function ($x) { return $x[0]; }, $retry);
                if (count($pending) === $before) {
                    foreach ($retry as [$c, $msg]) {
                        $this->conflict($c, $msg);
                        $report['conflicts']++;
                    }
                    break;
                }
            }
        } finally {
            $this->db->statement('SET @sync_apply = NULL');
        }
        return $report;
    }

    private function applyOne(array $c): void
    {
        $tbl = $c['tbl'];
        if (!isset($this->tables[$tbl])) {
            throw new \RuntimeException("Unknown table $tbl");
        }
        if ($this->branch && $this->direction === 'push' && $tbl === 'branches') {
            return; // branches are set up online; a clinic cannot change them
        }
        if ($c['op'] === 'delete') {
            $this->db->table($tbl)->where('uuid', $c['uuid'])->delete();
            return;
        }
        $data = $c['data'];
        $roles = null;
        if ($tbl === 'users') {
            $roles = $data['_roles'] ?? [];
            unset($data['_roles']);
        }
        foreach ($this->tables[$tbl]['fks'] as $col => $parent) {
            if (($data[$col] ?? null) === null) {
                continue;
            }
            $id = $this->db->table($parent)->where('uuid', $data[$col])->value('id');
            if (!$id) {
                throw new MissingParent("$tbl {$c['uuid']}: $parent {$data[$col]} not found");
            }
            $data[$col] = $id;
        }
        // only columns this database knows (the two sides may be a deploy apart)
        $known = array_flip(\Illuminate\Support\Facades\Schema::connection($this->db->getName())->getColumnListing($tbl));
        $data = array_intersect_key($data, $known);

        $this->db->transaction(function () use ($tbl, $c, $data, $roles) {
            $q = $this->db->table($tbl)->where('uuid', $c['uuid']);
            if ($this->branch && $this->direction === 'push' && config("sync.branch_scope.$tbl")) {
                $old = $q->first();
                $newIn = BranchScope::inScope($this->db, $tbl, $data + ['id' => $old ? $old->id : null], $this->branch);
                $oldIn = $old ? BranchScope::inScope($this->db, $tbl, (array) $old, $this->branch) : false;
                if (!$newIn && !$oldIn) {
                    throw new \RuntimeException('This clinic serves another branch and cannot change this record.');
                }
            }
            if ($tbl === 'queue_tokens') {
                $data = $this->freeTokenNumber($data, $c['uuid']);
            }
            if (isset(PublicCode::PREFIX[$tbl])) {
                $data = $this->settleCode($tbl, $data, $c['uuid'], $q->exists());
            }
            if ($q->exists()) {
                if ($this->direction === 'push') {
                    // the online server owns where a pushed file lives
                    $data = array_diff_key($data, array_flip($this->tables[$tbl]['cloud_owned'] ?? []));
                }
                $q->update($data);
            } else {
                $this->db->table($tbl)->insert($data + ['uuid' => $c['uuid']]);
            }
            if ($roles !== null) {
                $this->syncRoles($c['uuid'], $roles);
            }
            if (isset($this->newCodes[$c['uuid']])) {
                $this->logged(function () use ($tbl, $c) {
                    $this->db->table($tbl)->where('uuid', $c['uuid'])->update(['code' => $this->newCodes[$c['uuid']]]);
                });
                unset($this->newCodes[$c['uuid']]);
            }
            if (isset($this->renumbered[$c['uuid']])) {
                $this->logged(function () use ($c) {
                    $this->db->table('queue_tokens')->where('uuid', $c['uuid'])->update(['number' => $this->renumbered[$c['uuid']]]);
                });
                unset($this->renumbered[$c['uuid']]);
            }
        });
    }

    /**
     * Two sides can hand out the same queue number for one branch and day while they are apart.
     * The number only calls the patient. The clinic wins, so when the clinic pushes, the token already
     * online moves to the next free number; when the clinic pulls, the incoming token does. Either way
     * the change is logged (triggers on) so the other side converges instead of keeping its own numbering.
     */
    private function freeTokenNumber(array $data, string $uuid): array
    {
        if (!isset($data['number'], $data['day'])) return $data;
        $branch = $data['branch_id'] ?? null;
        $clash = $this->db->table('queue_tokens')
            ->where('day', $data['day'])->where('number', $data['number'])
            ->where('branch_id', $branch)->where('uuid', '!=', $uuid)->first();
        if (!$clash) return $data;
        $next = 1 + (int) $this->db->table('queue_tokens')->where('day', $data['day'])->where('branch_id', $branch)->max('number');
        if ($this->direction === 'push') {
            $this->logged(function () use ($clash, $next) {
                $this->db->table('queue_tokens')->where('id', $clash->id)->update(['number' => $next]);
            });
        } else {
            $data['number'] = $next;
            $this->renumbered[$uuid] = $next;
        }
        return $data;
    }

    private $renumbered = [];
    private $newCodes = [];

    /**
     * PNT-/DCTR- IDs while two sides are apart. The online server decides: a person arriving there without an ID (a
     * clinic not updated yet) or with one that is already somebody else's gets a new one, and the clinic hears of it.
     * On the clinic the online ID always wins; a local row holding the same ID gives it up and asks for its own again.
     */
    private function settleCode(string $tbl, array $data, string $uuid, bool $exists): array
    {
        if (!Schema::connection($this->db->getName())->hasColumn($tbl, 'code')) return $data;
        $code = $data['code'] ?? null;
        if (!$code) {
            unset($data['code']); // never blank an ID we already have
            if ($this->direction === 'push' && !$exists) {
                $this->newCodes[$uuid] = PublicCode::next($tbl, $this->db->getName());
            }
            return $data;
        }
        $clash = $this->db->table($tbl)->where('code', $code)->where('uuid', '!=', $uuid);
        if ($this->direction === 'push') {
            if (!$exists && $clash->exists()) {
                unset($data['code']);
                $this->newCodes[$uuid] = PublicCode::next($tbl, $this->db->getName());
            } elseif ($exists && !$this->db->table($tbl)->where('uuid', $uuid)->value('code') && !$clash->exists()) {
                $this->newCodes[$uuid] = $code;
            }
        } else {
            $clash->update(['code' => null]);
        }
        return $data;
    }

    /** Run a write with the change-log triggers switched back on. */
    private function logged(callable $fn): void
    {
        $this->db->statement('SET @sync_apply = NULL');
        try {
            $fn();
        } finally {
            $this->db->statement('SET @sync_apply = 1');
        }
    }

    private function syncRoles(string $userUuid, array $names): void
    {
        $uid = $this->db->table('users')->where('uuid', $userUuid)->value('id');
        $this->db->table('model_has_roles')->where('model_type', 'App\\Models\\User')->where('model_id', $uid)->delete();
        $roleIds = $this->db->table('roles')->where('guard_name', 'web')->whereIn('name', $names)->pluck('id');
        foreach ($roleIds as $rid) {
            $this->db->table('model_has_roles')->insert(['role_id' => $rid, 'model_type' => 'App\\Models\\User', 'model_id' => $uid]);
        }
    }

    private function conflict(array $c, string $error): void
    {
        $this->db->table('sync_conflicts')->insert([
            'tbl' => $c['tbl'],
            'uuid' => $c['uuid'],
            'direction' => $this->direction,
            'error' => mb_substr($error, 0, 2000),
            'payload' => json_encode($c),
        ]);
    }
}
