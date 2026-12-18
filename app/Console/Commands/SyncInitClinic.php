<?php

namespace App\Console\Commands;

use App\Sync\BranchScope;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * First-time setup of a clinic PC. The database was restored from a dump of the online database; this
 * records where in the online change log that dump was taken (so only newer changes are pulled), removes
 * the other branches' work, and starts the clinic's own change log empty.
 */
class SyncInitClinic extends Command
{
    protected $signature = 'sync:init-clinic {--branch= : branch code (default SYNC_BRANCH)} {--force : run again on a PC that has already synced}';
    protected $description = 'Prepare a clinic PC restored from an online database dump: set the pull position, keep only this branch, reset the change log';

    public function handle(): int
    {
        if (config('sync.role') !== 'clinic') {
            $this->error('Set SYNC_ROLE=clinic in .env first.');
            return self::FAILURE;
        }
        $code = strtoupper((string) ($this->option('branch') ?: config('sync.branch')));
        $branch = BranchScope::idForCode(DB::connection(), $code);
        if (!$branch) {
            $this->error("Unknown branch code '$code'. Use NSR, HEL or MOH (or set SYNC_BRANCH).");
            return self::FAILURE;
        }
        $state = DB::table('sync_state')->pluck('v', 'k');
        if (!$this->option('force') && (isset($state['pull_cursor']) || ($state['push_cursor'] ?? 0) > 0)) {
            $this->error('This PC has already synced. Running this again would drop changes that are not online yet. Use --force only on a fresh restore.');
            return self::FAILURE;
        }
        $pullFrom = (int) DB::table('sync_changes')->max('id'); // where the online log stood when the dump was taken

        DB::statement('SET @sync_apply = 1'); // pruning is not a change to sync
        try {
            $gone = $this->pruneOtherBranches($branch);
        } finally {
            DB::statement('SET @sync_apply = NULL');
        }
        DB::table('sync_changes')->truncate();
        DB::table('sync_conflicts')->truncate();
        foreach (['push_cursor' => 0, 'pull_cursor' => $pullFrom, 'initialized_at' => now()->toIso8601String(), 'branch' => $code] as $k => $v) {
            DB::table('sync_state')->updateOrInsert(['k' => $k], ['v' => (string) $v]);
        }
        $this->info("Clinic ready for $code: will pull online changes after #$pullFrom.");
        foreach ($gone as $t => $n) {
            if ($n) $this->line("  removed $n rows from $t (other branches)");
        }
        return self::SUCCESS;
    }

    /** @return array<string,int> rows removed per table */
    private function pruneOtherBranches(int $keep): array
    {
        $out = [];
        $del = function (string $tbl, callable $where) use (&$out) {
            $q = DB::table($tbl);
            $where($q);
            $out[$tbl] = ($out[$tbl] ?? 0) + $q->delete();
        };
        $db = DB::getDatabaseName();
        $foreign = DB::table('scan_requests')->whereNotNull('branch_id')->where('branch_id', '!=', $keep)->pluck('id')->all();
        // every table holding a request id (listed in the sync config or not)
        $linked = DB::table('information_schema.columns')->where('table_schema', $db)
            ->whereIn('column_name', ['request_id', 'scan_request_id'])->get(['table_name', 'column_name']);
        foreach (array_chunk($foreign, 500) as $ids) {
            foreach ($linked as $l) {
                $t = $l->table_name ?? $l->TABLE_NAME;
                $c = $l->column_name ?? $l->COLUMN_NAME;
                if (in_array($t, ['scan_requests', 'branch_transfers'], true)) continue;
                $del($t, function ($q) use ($c, $ids) { $q->whereIn($c, $ids); });
            }
        }
        $del('queue_tokens', function ($q) use ($keep) { $q->whereNotNull('branch_id')->where('branch_id', '!=', $keep); });
        $del('branch_transfers', function ($q) use ($keep) { $q->where('from_branch_id', '!=', $keep)->where('to_branch_id', '!=', $keep); });
        foreach (array_chunk($foreign, 500) as $ids) {
            $del('scan_requests', function ($q) use ($ids) { $q->whereIn('id', $ids); });
        }
        return $out;
    }
}
