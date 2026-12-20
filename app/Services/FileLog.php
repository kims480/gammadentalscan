<?php

namespace App\Services;

use App\Branches\BranchContext;
use App\Models\FileEvent;
use App\Models\ScanResults;
use App\Models\UploadJob;
use Illuminate\Support\Facades\Schema;

/**
 * The file activity log. Everything that happens to a result file or its upload leaves a line here: who, what, which
 * file and request, where it was stored, from which address. Writing a line can never break an upload, so every failure
 * is swallowed (and reported to the normal log).
 */
class FileLog
{
    const EVENTS = [
        'upload_created' => 'Upload queued',
        'upload_started' => 'Upload started',
        'upload_resumed' => 'Upload resumed',
        'upload_paused' => 'Upload paused',
        'upload_waiting' => 'Waiting for the connection',
        'upload_retried' => 'Retry requested',
        'upload_failed' => 'Upload failed',
        'upload_canceled' => 'Upload canceled',
        'upload_completed' => 'File saved',
        'cloud_copy_queued' => 'Cloud copy queued',
        'cloud_copy_started' => 'Cloud copy started',
        'cloud_copy_waiting' => 'Cloud copy waiting',
        'cloud_copy_retried' => 'Cloud copy retried',
        'cloud_copy_failed' => 'Cloud copy failed',
        'cloud_copy_canceled' => 'Cloud copy canceled',
        'cloud_copy_completed' => 'Cloud copy done',
        'file_saved' => 'File linked to the request',
        'file_deleted' => 'File removed from the request',
        'file_restored' => 'File restored',
        'file_purged' => 'File deleted for good',
        'file_moved' => 'File moved to its request folder',
        'file_move_failed' => 'File could not be moved',
        'file_delete_failed' => 'File could not be deleted',
        'file_copied' => 'Copy made on another storage',
        'file_copy_failed' => 'Copy to another storage failed',
        'storage_checked' => 'Storage checked',
        'partials_removed' => 'Unfinished uploads cleaned up',
        'storage_settings_changed' => 'Amazon S3 settings changed',
        'storage_settings_tested' => 'Amazon S3 settings tested',
    ];

    private static $ready;

    private static function ready(): bool
    {
        if (self::$ready) return true;
        try {
            self::$ready = Schema::hasTable('file_events'); // only a "yes" is remembered: the table may be created after a first miss
        } catch (\Throwable $e) {
            self::$ready = false;
        }
        return self::$ready;
    }

    /** @param array $c request_id, scan_result_id, upload_job_id, storage, file_name, size, detail, branch_id, user_id */
    public static function record(string $event, array $c = []): void
    {
        try {
            if (!self::ready()) return;
            $user = BranchContext::user();
            $console = app()->runningInConsole() && !app()->runningUnitTests();
            $req = request();
            FileEvent::create([
                'event' => $event,
                'request_id' => $c['request_id'] ?? null,
                'scan_result_id' => $c['scan_result_id'] ?? null,
                'upload_job_id' => $c['upload_job_id'] ?? null,
                'user_id' => array_key_exists('user_id', $c) ? $c['user_id'] : ($user ? $user->id : null),
                'branch_id' => $c['branch_id'] ?? null,
                'storage' => $c['storage'] ?? null,
                'file_name' => isset($c['file_name']) ? mb_substr((string) $c['file_name'], 0, 255) : null,
                'size' => $c['size'] ?? null,
                'detail' => isset($c['detail']) ? mb_substr((string) $c['detail'], 0, 500) : null,
                'ip' => $console ? null : $req->ip(),
                'device' => $console ? 'background job' : mb_substr((string) $req->userAgent(), 0, 190),
                'origin' => UploadJobs::origin(),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** A transfer changed state (called by UploadJobs for every change, whoever caused it). */
    public static function job(UploadJob $j, ?string $from, string $to): void
    {
        $push = $j->kind === 'push';
        $detail = $j->last_error;
        // "resumed" = it was running before and is going again (after a pause, a lost connection, a failure or a retry)
        $resumed = in_array($from, ['waiting_network', 'failed', 'canceled'], true) || ($from === 'queued' && ((int) $j->attempts > 0 || (bool) $j->remote_ref));
        $map = [
            'queued' => $from === null ? ($push ? 'cloud_copy_queued' : 'upload_created') : ($push ? 'cloud_copy_retried' : 'upload_retried'),
            'uploading' => $push ? 'cloud_copy_started' : ($resumed ? 'upload_resumed' : 'upload_started'),
            'waiting_network' => $push ? 'cloud_copy_waiting' : (stripos((string) $detail, 'paused') !== false ? 'upload_paused' : 'upload_waiting'),
            'failed' => $push ? 'cloud_copy_failed' : ($to === 'failed' && UploadJobs::isCopy($j) ? 'file_copy_failed' : 'upload_failed'),
            'canceled' => $push ? 'cloud_copy_canceled' : 'upload_canceled',
            'completed' => $push ? 'cloud_copy_completed' : 'upload_completed',
        ];
        if (!isset($map[$to])) return;
        if ($to === 'completed') $detail = null;
        $c = [
            'request_id' => $j->scan_request_id,
            'scan_result_id' => $j->scan_result_id,
            'upload_job_id' => $j->id,
            'branch_id' => $j->branch_id,
            'storage' => $j->destination,
            'file_name' => $j->file_name,
            'size' => $j->size,
            'detail' => $detail,
        ];
        // a person acting right now is recorded by record(); a background job falls back to who started the transfer
        if (!BranchContext::user() && $j->created_by) $c['user_id'] = $j->created_by;
        self::record($map[$to], $c);
    }

    /** A result file (a scan_results row) was saved, removed or restored. */
    public static function result(string $event, ScanResults $row, ?string $detail = null): void
    {
        self::record($event, [
            'request_id' => $row->request_id,
            'scan_result_id' => $row->id,
            'storage' => $row->storage ?: 'gdrive',
            'file_name' => $row->file_name,
            'size' => $row->size,
            'detail' => $detail,
        ]);
    }
}
