<?php

namespace App\Console\Commands;

use App\Sync\FilePusher;
use App\Sync\SyncClient;
use Illuminate\Console\Command;

class SyncFiles extends Command
{
    protected $signature = 'sync:files {--limit=20}';
    protected $description = 'Offline mode (clinic PC): copy scan files to the cloud storage chosen for each file';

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
        $pusher->ensureJobs();
        $client = new SyncClient();
        if (!$client->online()) {
            $pusher->markWaitingForNetwork();
            $this->line('Not pushing files: ' . $client->reason);
            return self::SUCCESS;
        }
        $r = $pusher->run((int) $this->option('limit'));
        $this->info(sprintf('Files: %d pushed, %d waiting (record or internet), %d failed (retried automatically), %d canceled', $r['pushed'], $r['waiting'], $r['failed'], $r['canceled']));
        return $r['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
