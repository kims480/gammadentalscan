<?php

namespace App\Console\Commands;

use App\Sync\FilePusher;
use App\Sync\SyncClient;
use Illuminate\Console\Command;

class SyncFiles extends Command
{
    protected $signature = 'sync:files {--limit=20}';
    protected $description = 'Offline mode (clinic PC): upload scan files whose "push to cloud" toggle is on';

    public function handle(): int
    {
        if (!config('sync.enabled') || config('sync.role') !== 'clinic') {
            $this->warn('Sync is off, or this is not a clinic instance.');
            return self::SUCCESS;
        }
        $pusher = new FilePusher();
        if (!$pusher->pending()->exists()) {
            $this->line('No files waiting.');
            return self::SUCCESS;
        }
        $client = new SyncClient();
        if (!$client->online()) {
            $this->line('Not pushing files: ' . $client->reason);
            return self::SUCCESS;
        }
        $r = $pusher->run((int) $this->option('limit'));
        $this->info(sprintf('Files: %d pushed, %d waiting for their record, %d failed (retried automatically)', $r['pushed'], $r['waiting'], $r['failed']));
        return $r['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
