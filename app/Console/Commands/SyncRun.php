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
        if (!$client->online()) {
            DB::table('sync_state')->updateOrInsert(['k' => 'last_attempt_offline'], ['v' => now()->toIso8601String()]);
            $this->line('Not syncing: ' . $client->reason . ' Changes stay queued.');
            return self::SUCCESS;
        }
        try {
            $r = $client->run();
        } catch (\Throwable $e) {
            $this->error('Sync failed: ' . $e->getMessage());
            return self::FAILURE;
        }
        $this->info(sprintf('Synced: %d pushed, %d pulled, %d skipped (local edit wins), %d conflicts', $r['pushed'], $r['pulled'], $r['skipped'], $r['conflicts']));
        return self::SUCCESS;
    }
}
