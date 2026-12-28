<?php

namespace App\Services;

use App\Models\ScanResults;
use App\Models\UploadJob;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The one place that creates and advances upload jobs (browser uploads and clinic pushes alike).
 *
 * Synced rows (upload_jobs) are written on STATE CHANGES only. The busy numbers (bytes done, percent) go to
 * upload_progress, a table that is never synced, so a large upload cannot flood sync_changes.
 */
class UploadJobs
{
    /** Browser uploads report progress every second or two; no news for this long means the page is gone. */
    const BROWSER_SILENCE = 150;      // seconds
    const BROWSER_QUEUED_MAX = 900;   // seconds a browser upload may sit in "queued" before it is called failed
    const PUSH_SILENCE = 1200;        // seconds without a heartbeat from a clinic push

    public static function origin(): string
    {
        return \App\Sync\ClinicFiles::isClinic() ? 'clinic' : 'cloud';
    }

    public static function create(array $a): UploadJob
    {
        $user = \App\Branches\BranchContext::user();
        $job = UploadJob::create($a + [
            'kind' => 'upload',
            'status' => 'queued',
            'origin' => self::origin(),
            'created_by' => $user ? $user->id : null,
            'attempts' => 0,
            'bytes_done' => 0,
            'percent' => 0,
        ]);
        \App\Services\FileLog::job($job, null, 'queued');
        return $job;
    }

    /**
     * Moves a job to a new state. A write happens only when something actually changed, so repeated reports
     * (a page polling, a retry loop) do not create sync traffic.
     */
    public static function transition(UploadJob $j, string $status, array $extra = []): UploadJob
    {
        $now = now();
        $from = $j->status;
        $set = ['status' => $status] + $extra;
        if ($status === 'uploading') {
            if (!$j->started_at || in_array($j->status, ['failed', 'canceled', 'completed'], true)) $set['started_at'] = $now;
            $set['finished_at'] = null;
        }
        if (in_array($status, ['completed', 'failed', 'canceled'], true)) {
            $set['finished_at'] = $now;
        }
        if ($status === 'completed') {
            $set['percent'] = 100;
            $set['bytes_done'] = $j->size ?: ($extra['bytes_done'] ?? $j->bytes_done);
            $set['last_error'] = null;
            $set['next_attempt_at'] = null;
        }
        $j->fill($set);
        if ($j->isDirty()) $j->save();
        if ($from !== $status) FileLog::job($j, $from, $status); // every state change is on the record, whoever caused it
        if (!$j->isActive()) {
            DB::table('upload_progress')->where('job_id', $j->id)->delete();
        } elseif ($status === 'uploading') {
            self::beat($j, (int) ($set['bytes_done'] ?? 0));
        }
        return $j;
    }

    public static function start(UploadJob $j, array $extra = []): UploadJob
    {
        return self::transition($j, 'uploading', $extra);
    }

    public static function complete(UploadJob $j, array $extra = []): UploadJob
    {
        // a browser upload that arrives is one attempt (a failed attempt was counted when it failed), so the count is the real number of tries
        if ($j->kind === 'upload' && $j->status !== 'completed' && !array_key_exists('attempts', $extra)) {
            $extra['attempts'] = $j->attempts + 1;
        }
        return self::transition($j, 'completed', $extra);
    }

    public static function fail(UploadJob $j, string $error, ?\DateTimeInterface $nextAttempt = null, bool $countAttempt = true): UploadJob
    {
        return self::transition($j, 'failed', [
            'last_error' => mb_substr($error, 0, 500),
            'attempts' => $j->attempts + ($countAttempt ? 1 : 0),
            'next_attempt_at' => $nextAttempt,
        ]);
    }

    public static function waitForNetwork(UploadJob $j, ?string $error = null, ?\DateTimeInterface $nextAttempt = null, bool $countAttempt = false): UploadJob
    {
        return self::transition($j, 'waiting_network', [
            'last_error' => $error !== null ? mb_substr($error, 0, 500) : $j->last_error,
            'attempts' => $j->attempts + ($countAttempt ? 1 : 0),
            'next_attempt_at' => $nextAttempt,
        ]);
    }

    public static function cancel(UploadJob $j): UploadJob
    {
        return self::transition($j, 'canceled', ['next_attempt_at' => null]);
    }

    /** Back in the queue (manual retry, or a browser retrying the same file). */
    public static function requeue(UploadJob $j): UploadJob
    {
        return self::transition($j, 'queued', ['next_attempt_at' => null, 'finished_at' => null, 'last_error' => null, 'percent' => 0, 'bytes_done' => 0]);
    }

    /** Live progress: never touches the synced table. Returns true when somebody canceled the job meanwhile. */
    public static function progress(UploadJob $j, int $bytes): bool
    {
        $status = UploadJob::withoutGlobalScopes()->whereKey($j->id)->value('status');
        if ($status === 'canceled') return true;
        if ($status === 'queued' || $status === 'waiting_network') {
            self::start($j->refresh());
        }
        self::beat($j, $bytes);
        return false;
    }

    private static function beat(UploadJob $j, int $bytes): void
    {
        $pct = $j->size > 0 ? (int) min(99, floor($bytes * 100 / $j->size)) : 0;
        DB::table('upload_progress')->updateOrInsert(['job_id' => $j->id], ['bytes_done' => max(0, $bytes), 'percent' => $pct, 'updated_at' => now()]);
    }

    public static function isCanceled(UploadJob $j): bool
    {
        return UploadJob::withoutGlobalScopes()->whereKey($j->id)->value('status') === 'canceled';
    }

    /** Active jobs nobody is working on any more (closed tab, power cut on the clinic PC) must not look busy forever. */
    public static function reapStale(bool $force = false): void
    {
        if (!$force && !Cache::add('upload_jobs_reaped', 1, 20)) return;
        $now = now();
        $beats = DB::table('upload_progress')->pluck('updated_at', 'job_id');
        $jobs = UploadJob::withoutGlobalScopes()->where('origin', self::origin())->whereIn('status', ['uploading', 'queued'])->get();
        foreach ($jobs as $j) {
            $last = $beats[$j->id] ?? null;
            $last = $last ? \Carbon\Carbon::parse($last) : ($j->updated_at ?: $j->created_at);
            $age = $last ? $last->diffInSeconds($now, true) : 0;
            if ($j->kind === 'upload') {
                $limit = $j->status === 'queued' ? self::BROWSER_QUEUED_MAX : self::BROWSER_SILENCE;
                if ($age > $limit) {
                    self::fail($j, 'The upload was interrupted (the page was closed or the connection was lost). Open the request and upload the file again.');
                }
            } elseif ($j->status === 'uploading' && $age > self::PUSH_SILENCE) {
                // the clinic PC stopped in the middle of a push: the file is still safe locally, try again
                self::transition($j, 'queued', ['last_error' => 'Interrupted, will try again.']);
            }
        }
    }

    /** Pushes only: delay before the next automatic try. */
    public static function backoff(int $attempts): ?\Carbon\Carbon
    {
        $max = (int) config('sync.files.max_attempts', 10);
        if ($attempts >= $max) return null;
        return now()->addMinutes(min(30, 2 ** max(0, $attempts - 1)));
    }

    /** The clinic's push job for a file: reuse the open one, otherwise start a new one. */
    public static function pushJob(ScanResults $row, string $target): UploadJob
    {
        $job = UploadJob::withoutGlobalScopes()->where('scan_result_id', $row->id)->where('kind', 'push')
            ->whereIn('status', array_merge(UploadJob::ACTIVE, ['failed']))->orderByDesc('id')->first();
        if ($job) {
            if ($job->destination !== $target && $job->isActive()) {
                $job->forceFill(['destination' => $target])->save();
            }
            return $job;
        }
        $req = \App\Models\ScanRequests::withoutGlobalScopes()->whereKey($row->request_id)->first();
        $job = new UploadJob([
            'scan_request_id' => $row->request_id,
            'scan_result_id' => $row->id,
            'branch_id' => $req ? $req->branch_id : null,
            'file_name' => $row->file_name,
            'size' => $row->size,
            'mime' => \App\Support\FileGateway::TYPES[strtolower((string) $row->file_ext)] ?? 'application/octet-stream',
            'kind' => 'push',
            'destination' => $target,
            'status' => 'queued',
            'origin' => self::origin(),
            'created_by' => $row->uploaded_by,
        ]);
        $job->save();
        return $job;
    }

    /**
     * A browser upload to Google Drive of a file that is already stored somewhere else: a "Copy to Google Drive".
     * $resultStorage saves a query when the caller already knows where the file is stored.
     */
    public static function isCopy(UploadJob $j, ?string $resultStorage = null): bool
    {
        if ($j->kind !== 'upload' || $j->destination !== 'gdrive' || !$j->scan_result_id) return false;
        if ($resultStorage === null) {
            $resultStorage = (string) ScanResults::withoutGlobalScopes()->withTrashed()->whereKey($j->scan_result_id)->value('storage');
        }
        return $resultStorage !== '' && $resultStorage !== 'gdrive';
    }

    /** The API shape, with live progress merged in for jobs still running. */
    public static function view(UploadJob $j, ?array $beat = null): array
    {
        $percent = (int) $j->percent;
        $done = (int) $j->bytes_done;
        $live = false;
        if ($j->isActive() && $j->status === 'uploading') {
            if ($beat) {
                $percent = (int) $beat['percent'];
                $done = (int) $beat['bytes_done'];
                $live = true;
            }
        }
        $own = $j->origin === self::origin();
        return [
            'id' => $j->id,
            'uuid' => $j->uuid,
            'branch_id' => $j->branch_id,
            'branch' => $j->relationLoaded('branch') && $j->branch ? ($j->branch->code ?? $j->branch->name ?? null) : null,
            'scan_request_id' => $j->scan_request_id,
            'rq_num' => $j->relationLoaded('scanRequest') && $j->scanRequest ? $j->scanRequest->rq_num : null,
            'patient' => $j->relationLoaded('scanRequest') && $j->scanRequest && $j->scanRequest->relationLoaded('patient') && $j->scanRequest->patient ? $j->scanRequest->patient->display_name : null,
            'scan_result_id' => $j->scan_result_id,
            'file_name' => $j->file_name,
            'size' => $j->size,
            'mime' => $j->mime,
            'kind' => $j->kind,
            'is_copy' => self::isCopy($j),
            'destination' => $j->destination,
            'status' => $j->status,
            'bytes_done' => $done,
            'percent' => $percent,
            'live' => $live,
            'attempts' => $j->attempts,
            'last_error' => $j->last_error,
            'origin' => $j->origin,
            // a clinic push can only be steered from the clinic PC that runs it
            'this_server' => $own,
            'next_attempt_at' => $j->next_attempt_at ? $j->next_attempt_at->toIso8601String() : null,
            'created_by' => $j->relationLoaded('creator') && $j->creator ? $j->creator->name : null,
            'started_at' => $j->started_at ? $j->started_at->toIso8601String() : null,
            'finished_at' => $j->finished_at ? $j->finished_at->toIso8601String() : null,
            'created_at' => $j->created_at ? $j->created_at->toIso8601String() : null,
            'updated_at' => $j->updated_at ? $j->updated_at->toIso8601String() : null,
        ];
    }

    public static function beats(array $ids): array
    {
        if (!$ids) return [];
        return DB::table('upload_progress')->whereIn('job_id', $ids)->get()->keyBy('job_id')->map(function ($r) {
            return (array) $r;
        })->all();
    }
}
