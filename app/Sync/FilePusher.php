<?php

namespace App\Sync;

use App\Models\ScanResults;
use App\Models\UploadJob;
use App\Services\ScanFileStorage;
use App\Services\UploadJobs;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Clinic side: copies each file to the online storage that was chosen for IT (Google Drive, Amazon S3 or the hosting
 * server), then tells the online row where the copy is. Every file has a push job (upload monitor); a failed or
 * offline push is retried automatically with a growing delay, and the file itself never leaves the clinic file server.
 */
class FilePusher
{
    /** Files that still want a copy online. */
    public function pending()
    {
        return ScanResults::whereNotNull('clinic_key')->whereNull('pushed_at')
            ->where(function ($q) {
                $q->whereNotNull('push_target')->orWhere('push_to_cloud', 1);
            })->orderBy('id');
    }

    /** Makes sure each waiting file has a job the monitor can show (also while offline). */
    public function ensureJobs(): int
    {
        $n = 0;
        foreach ($this->pending()->get() as $row) {
            $target = ClinicFiles::targetFor($row);
            if ($target) {
                UploadJobs::pushJob($row, $target);
                $n++;
            }
        }
        return $n;
    }

    /** No internet: every waiting push is "waiting for internet" (one write per job, only if it is not already). */
    public function markWaitingForNetwork(string $reason = 'Waiting for the internet.'): int
    {
        $n = 0;
        foreach ($this->pending()->get() as $row) {
            $target = ClinicFiles::targetFor($row);
            if (!$target) continue;
            $job = UploadJobs::pushJob($row, $target);
            if ($job->status === 'queued') {
                UploadJobs::waitForNetwork($job, $reason);
                $n++;
            }
        }
        return $n;
    }

    private function post(string $path, array $body)
    {
        $json = json_encode($body);
        $t = (string) time();
        return Http::timeout(60)->withHeaders([
            'X-Sync-Time' => $t,
            'X-Sync-Signature' => Signature::make((string) config('sync.secret'), $t, $json),
            'Accept' => 'application/json',
        ])->withBody($json, 'application/json')->post(rtrim((string) config('sync.remote_url'), '/') . '/api/sync/files/' . $path);
    }

    private function due(UploadJob $job): bool
    {
        if ($job->next_attempt_at && $job->next_attempt_at->isFuture()) return false;
        if (in_array($job->status, ['queued', 'waiting_network'], true)) return true;
        // a failed push is retried automatically only while it still has a retry time (see sync.files.max_attempts)
        return $job->status === 'failed' && $job->next_attempt_at !== null;
    }

    /** @return array{pushed:int, failed:int, waiting:int, canceled:int} */
    public function run(int $limit = 20): array
    {
        $out = ['pushed' => 0, 'failed' => 0, 'waiting' => 0, 'canceled' => 0];
        UploadJobs::reapStale(true);
        $done = 0;
        foreach ($this->pending()->get() as $row) {
            if ($done >= $limit) break;
            $target = ClinicFiles::targetFor($row);
            if (!$target) continue;
            $job = UploadJobs::pushJob($row, $target);
            if (!$this->due($job)) continue;
            $done++;
            $this->attempt($row, $job, $target, $out);
        }
        return $out;
    }

    /** Push one file now (the monitor's "Push now"), whatever its back-off says. */
    public function runJob(UploadJob $job): array
    {
        $out = ['pushed' => 0, 'failed' => 0, 'waiting' => 0, 'canceled' => 0];
        $row = ScanResults::whereNotNull('clinic_key')->find($job->scan_result_id);
        if (!$row || $row->pushed_at) return $out;
        $target = ClinicFiles::targetFor($row) ?: $job->destination;
        $row->forceFill(['push_target' => $target, 'push_to_cloud' => 1])->save();
        $this->attempt($row, $job, $target, $out);
        return $out;
    }

    private function attempt(ScanResults $row, UploadJob $job, string $target, array &$out): void
    {
        try {
            UploadJobs::start($job, ['size' => $job->size ?: $this->fileSize($row), 'last_error' => null]);
            $info = $this->push($row, $job, $target);
            $row->forceFill(['pushed_at' => now(), 'push_error' => null])->save();
            UploadJobs::complete($job, array_filter(['destination' => $info['storage'] ?? null, 'remote_ref' => $info['ref'] ?? null]));
            $out['pushed']++;
        } catch (\Throwable $e) {
            $job->refresh();
            if ($e instanceof UploadCanceled || $job->status === 'canceled') {
                $out['canceled']++;
                return;
            }
            $msg = mb_substr($e->getMessage(), 0, 255);
            if ($e instanceof RetryLater) {
                UploadJobs::transition($job, 'queued', ['last_error' => $msg, 'next_attempt_at' => now()->addSeconds(30)]);
                $out['waiting']++;
            } elseif ($e instanceof ConnectionException) {
                UploadJobs::waitForNetwork($job, 'The internet or the online server was not reachable.', UploadJobs::backoff($job->attempts + 1), true);
                $msg = 'Waiting for the internet.';
                $out['waiting']++;
            } else {
                UploadJobs::fail($job, $msg, UploadJobs::backoff($job->attempts + 1));
                $out['failed']++;
            }
            if ($row->push_error !== $msg) {
                $row->forceFill(['push_error' => $msg])->save();
            }
        }
    }

    private function fileSize(ScanResults $row): ?int
    {
        $path = ScanFileStorage::gateway()->path((string) $row->clinic_key);
        return is_file($path) ? filesize($path) : null;
    }

    /** @return array{storage?:string, ref?:string} where the online copy ended up */
    private function push(ScanResults $row, UploadJob $job, string $target): array
    {
        $path = ScanFileStorage::gateway()->path((string) $row->clinic_key);
        if (!is_file($path)) {
            throw new \RuntimeException('The file is missing from the clinic file server.');
        }
        $tick = $this->ticker($job);
        if ($target === 'gdrive') {
            // a Drive copy that was made before a failed "complete" step is not uploaded twice
            $id = $job->remote_ref;
            if (!$id) {
                $id = (new GoogleDriveUploader())->upload($path, (string) $row->file_name, (string) config('sync.files.gdrive_folder'), $this->mime($row), $tick);
                $job->forceFill(['remote_ref' => $id])->save();
            }
            $res = $this->post('complete', ['uuid' => $row->uuid, 'storage' => 'gdrive', 'file_id' => $id, 'folder_id' => config('sync.files.gdrive_folder')]);
            $this->expect($res, 'complete');
            return ['storage' => 'gdrive', 'ref' => $id];
        }
        $body = ['uuid' => $row->uuid, 'name' => $row->file_name, 'type' => $this->mime($row)];
        if (in_array($target, ClinicFiles::TARGETS, true)) $body['storage'] = $target;
        $res = $this->post('presign', $body);
        if ($res->status() === 409 && $res->json('retry')) {
            throw new RetryLater('Waiting for the file record to sync first.');
        }
        $this->expect($res, 'presign');
        $plan = $res->json();
        $this->put($plan, $path, $this->mime($row), $tick);
        $this->expect($this->post('complete', ['uuid' => $row->uuid, 'storage' => $plan['storage'], 'key' => $plan['key']]), 'complete');
        return ['storage' => $plan['storage'], 'ref' => $plan['key']];
    }

    /** Called with the bytes sent so far: writes live progress (not synced) about once a second and notices a Cancel. */
    private function ticker(UploadJob $job): \Closure
    {
        $last = 0.0;
        return function (int $bytes, bool $force = false) use ($job, &$last) {
            $now = microtime(true);
            if (!$force && $now - $last < 1.0) return;
            $last = $now;
            if (UploadJobs::progress($job, $bytes)) {
                throw new UploadCanceled('Canceled.');
            }
        };
    }

    private function mime(ScanResults $row): string
    {
        return \App\Support\FileGateway::TYPES[strtolower((string) $row->file_ext)] ?? 'application/octet-stream';
    }

    private function expect($res, string $step): void
    {
        if (!$res->successful()) {
            throw new \RuntimeException("Online server refused $step: " . ($res->json('message') ?: 'HTTP ' . $res->status()));
        }
    }

    private function put(array $plan, string $path, string $mime, \Closure $tick): void
    {
        $size = filesize($path);
        if (empty($plan['chunked'])) { // S3: one signed PUT
            $fh = fopen($path, 'rb');
            try {
                $res = Http::timeout(3600)->withHeaders(['Content-Type' => $mime])
                    ->withOptions(['progress' => function ($dlTotal, $dlNow, $ulTotal, $ulNow) use ($tick) {
                        $tick((int) $ulNow);
                    }])
                    ->withBody(Utils::streamFor($fh), $mime)->put($plan['url']);
            } finally {
                if (is_resource($fh)) fclose($fh);
            }
            if (!$res->successful()) {
                throw new \RuntimeException('Upload to online storage failed (HTTP ' . $res->status() . ').');
            }
            return;
        }
        $chunk = (int) config('sync.files.chunk');
        $fh = fopen($path, 'rb');
        $offset = 0;
        try {
            do {
                $data = fread($fh, $chunk);
                $url = $plan['url'] . (strpos($plan['url'], '?') === false ? '?' : '&') . 'offset=' . $offset . '&total=' . $size;
                $res = Http::timeout(600)->withBody($data, 'application/octet-stream')->put($url);
                if (!$res->successful()) {
                    throw new \RuntimeException('Upload to online storage failed (HTTP ' . $res->status() . ': ' . mb_substr($res->body(), 0, 120) . ').');
                }
                $offset += strlen($data);
                $tick($offset, true);
            } while ($offset < $size);
        } finally {
            fclose($fh);
        }
    }
}
