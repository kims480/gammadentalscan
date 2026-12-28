<?php

namespace App\Sync;

use Illuminate\Support\Facades\DB;

/** Turns rows of sync_changes (after a cursor) into portable payloads: ids are dropped, foreign keys become uuids. */
class ChangeExporter
{
    private $db;
    private $tables;
    private $uuidCache = [];

    public function __construct($connection = null)
    {
        $this->db = DB::connection($connection);
        $this->tables = config('sync.tables');
    }

    /** @return array{changes: array, cursor: int, more: bool} */
    public function since(int $cursor, int $limit = 300, ?int $branch = null): array
    {
        $rows = $this->db->table('sync_changes')->where('id', '>', $cursor)->orderBy('id')->limit($limit + 1)->get();
        $more = $rows->count() > $limit;
        $rows = $rows->take($limit);
        if ($rows->isEmpty()) {
            return ['changes' => [], 'cursor' => $cursor, 'more' => false];
        }
        $newCursor = (int) $rows->max('id');

        // only the latest entry per row matters; the payload always reflects the row as it is now
        $last = [];
        $moved = [];
        foreach ($rows as $r) {
            $k = $r->tbl . '|' . $r->uuid;
            $last[$k] = $r;
            if ($r->op === 'moved') $moved[$k] = true; // a branch transfer: the branch it left must hear of it once
        }
        $changes = [];
        foreach ($last as $r) {
            if (!isset($this->tables[$r->tbl])) {
                continue;
            }
            $c = $this->describe($r->tbl, $r->uuid, $r->op, $branch, !empty($moved[$r->tbl . '|' . $r->uuid]));
            if ($c) $changes[] = $c;
        }
        $order = array_flip(array_keys($this->tables));
        usort($changes, function ($a, $b) use ($order) {
            // deletes go last and children first; upserts go parents first
            if (($a['op'] === 'delete') !== ($b['op'] === 'delete')) {
                return $a['op'] === 'delete' ? 1 : -1;
            }
            $d = $order[$a['tbl']] <=> $order[$b['tbl']];
            return $a['op'] === 'delete' ? -$d : $d;
        });
        return ['changes' => $changes, 'cursor' => $newCursor, 'more' => $more];
    }

    private function describe(string $tbl, string $uuid, string $op, ?int $branch = null, bool $moved = false): ?array
    {
        if ($op !== 'delete') {
            $row = $this->db->table($tbl)->where('uuid', $uuid)->first();
            if ($row) {
                // a clinic serving one branch only receives that branch's work (and what is shared)
                if ($branch && !BranchScope::inScope($this->db, $tbl, (array) $row, $branch, $moved)) return null;
                return ['tbl' => $tbl, 'uuid' => $uuid, 'op' => 'upsert', 'data' => $this->payload($tbl, (array) $row)];
            }
        }
        return ['tbl' => $tbl, 'uuid' => $uuid, 'op' => 'delete'];
    }

    private function payload(string $tbl, array $row): array
    {
        $id = $row['id'];
        unset($row['uuid']);
        if (!isset(\App\Support\PublicCode::PREFIX[$tbl])) unset($row['id']); // a PNT-/DCTR- ID is the same on every side
        foreach ($this->tables[$tbl]['local'] ?? [] as $col) {
            unset($row[$col]);
        }
        foreach ($this->tables[$tbl]['fks'] as $col => $parent) {
            $row[$col] = $row[$col] === null ? null : $this->uuidOf($parent, $row[$col]);
        }
        if ($tbl === 'users') {
            // roles travel inside the user (model_has_roles has no id/uuid of its own)
            $row['_roles'] = $this->db->table('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('model_has_roles.model_type', 'App\\Models\\User')
                ->where('model_has_roles.model_id', $id)
                ->pluck('roles.name')->all();
        }
        return $row;
    }

    private function uuidOf(string $table, $id): ?string
    {
        $k = $table . ':' . $id;
        if (!array_key_exists($k, $this->uuidCache)) {
            $this->uuidCache[$k] = $this->db->table($table)->where('id', $id)->value('uuid');
        }
        return $this->uuidCache[$k];
    }
}
