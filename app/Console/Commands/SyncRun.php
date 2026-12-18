<?php

namespace App\Console\Commands;

use App\Sync\SyncClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncRun extends Command
{
    protected $signature = 'sync:run';
    protected $description = 'Offline mode (clinic PC): push local changes to the online server, then pull online changes';

    public function handle(): int
    {
        if (!config('sync.enabled') || config('sync.role') !== 'clinic') {
            $this->warn('Sync is off, or this is not a clinic instance (SYNC_ENABLED, SYNC_ROLE=clinic).');
            return self::SUCCESS;
        }
        $client = new SyncClient();
        $set = function ($k, $v) {
            DB::table('sync_state')->updateOrInsert(['k' => $k], ['v' => $v === null ? null : (string) $v]);
        };
        $set('last_attempt_at', now()->toIso8601String());
        if (!$client->online()) {
            $set('cloud_reachable', '0');
            $set('last_error', $client->reason);
            $this->line('Not syncing: ' . $client->reason . ' Changes stay queued.');
            return self::SUCCESS;
        }
        $set('cloud_reachable', '1');
        $set('syncing_since', now()->toIso8601String());
        try {
            $r = $client->run();
            $set('last_error', null);
        } catch (\Throwable $e) {
            $set('last_error', mb_substr($e->getMessage(), 0, 250));
            $this->error('Sync failed: ' . $e->getMessage());
            return self::FAILURE;
        } finally {
            $set('syncing_since', null);
        }
        $this->info(sprintf('Synced: %d pushed, %d pulled, %d skipped (local edit wins), %d conflicts', $r['pushed'], $r['pulled'], $r['skipped'], $r['conflicts']));
        return self::SUCCESS;
    }
}
