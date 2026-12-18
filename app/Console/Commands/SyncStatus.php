<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncStatus extends Command
{
    protected $signature = 'sync:status';
    protected $description = 'Show how many changes are waiting to sync and the last sync time';

    public function handle(): int
    {
        $state = DB::table('sync_state')->pluck('v', 'k');
        $push = (int) ($state['push_cursor'] ?? 0);
        $this->table(['Item', 'Value'], [
            ['role', config('sync.role') . (config('sync.enabled') ? '' : ' (disabled)')],
            ['changes waiting to push', DB::table('sync_changes')->where('id', '>', $push)->count()],
            ['last sync', $state['last_sync_at'] ?? 'never'],
            ['conflicts logged', DB::table('sync_conflicts')->count()],
        ]);
        return self::SUCCESS;
    }
}
