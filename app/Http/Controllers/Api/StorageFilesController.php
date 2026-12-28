<?php

namespace App\Http\Controllers\Api;

use App\Branches\BranchContext;
use App\Http\Controllers\Controller;
use App\Models\ScanRequests;
use App\Models\ScanResults;
use App\Models\UploadJob;
use App\Models\User;
use App\Services\FileLog;
use App\Services\ScanFileStorage;
use App\Sync\ClinicFiles;
use App\Support\PatientName;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Storage files: what is kept where (hosting/clinic server, Amazon S3, the on-premises file server, Google Drive),
 * and a check of the real storage against the records.
 *  - list and summary: SUPER_ADMIN, DEVELOPER, ADMIN (a branch's admin sees its own branch's files)
 *  - check: owners and the main branch's admin (it looks at the whole storage, every branch)
 *  - clean unfinished uploads: SUPER_ADMIN, DEVELOPER
 */
class StorageFilesController extends Controller
{
    const DRIVERS = ['server', 's3', 'onprem', 'gdrive'];
    const CAP = 200;

    public function __construct()
    {
        $this->middleware('role:SUPER_ADMIN|DEVELOPER|ADMIN');
        $this->middleware('role:SUPER_ADMIN|DEVELOPER')->only(['cleanPartials', 'reorganize']);
    }

    private function labels(): array
    {
        return [
            'server' => ClinicFiles::isClinic() ? 'Clinic file server' : 'Hosting server',
            's3' => 'Amazon S3',
            'onprem' => 'On-premises file server',
            'gdrive' => 'Google Drive',
        ];
    }

    private function inDriver($q, string $driver)
    {
        return $driver === 'gdrive'
            ? $q->where(function ($w) {
                $w->whereNull('storage')->orWhere('storage', 'gdrive');
            })
            : $q->where('storage', $driver);
    }

    /** Only the results of requests this person may see (the request model carries the branch scope). */
    private function visible($q)
    {
        return $q->whereIn('request_id', ScanRequests::select('id'));
    }

    public function summary()
    {
        $labels = $this->labels();
        $default = ScanFileStorage::driver();
        $out = [];
        foreach (self::DRIVERS as $d) {
            $q = $this->visible($this->inDriver(ScanResults::query(), $d));
            $out[] = [
                'storage' => $d,
                'label' => $labels[$d],
                'configured' => ScanFileStorage::configured($d),
                'default' => $d === $default,
                'files' => (int) (clone $q)->count(),
                'bytes' => (int) (clone $q)->sum('size'),
                'disk' => $d === 'server' ? ScanFileStorage::diskSpace() : null,
                'check' => $d === 'gdrive' ? null : Cache::get('storage_check_' . $d . '_summary'),
            ];
        }
        return response()->json(['success' => true, 'storages' => $out, 'clinic' => ClinicFiles::isClinic(), 'can_check' => BranchContext::seesAll()]);
    }

    public function files(Request $request)
    {
        $data = $request->validate(['storage' => 'required|in:' . implode(',', self::DRIVERS)]);
        $driver = $data['storage'];
        $q = $this->visible($this->inDriver(ScanResults::query(), $driver));
        if ($request->boolean('deleted')) $q->onlyTrashed();
        if ($term = trim((string) $request->input('q'))) {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $term) . '%';
            $q->where(function ($w) use ($like) {
                $w->where('file_name', 'like', $like)->orWhere('comment', 'like', $like)
                    ->orWhereIn('request_id', ScanRequests::where('rq_num', 'like', $like)->select('id'))->orWhereIn('request_id', PatientName::requestIdsLike($like));
            });
        }
        $check = Cache::get('storage_check_' . $driver . '_ids');
        if ($state = $request->input('state')) {
            $ids = $check ? ($state === 'missing' ? $check['missing'] : ($state === 'size' ? $check['mismatch'] : [])) : [];
            $q->whereIn('id', $ids ?: [0]);
        }
        $per = min(100, max(10, (int) $request->input('per_page', 25)));
        $sort = in_array($request->input('sort'), ['file_name', 'size', 'created_at'], true) ? $request->input('sort') : 'created_at';
        $page = $q->orderBy($sort, $request->input('dir') === 'asc' ? 'asc' : 'desc')->orderByDesc('id')->paginate($per);
        $rq = ScanRequests::withoutGlobalScopes()->whereIn('id', $page->pluck('request_id')->unique()->all())->pluck('rq_num', 'id');
        $names = PatientName::forRequests($page->pluck('request_id'));
        $who = User::whereIn('id', $page->pluck('uploaded_by')->filter()->unique()->all())->pluck('name', 'id');
        return response()->json([
            'success' => true,
            'data' => $page->getCollection()->map(function ($r) use ($rq, $names, $who, $check) {
                $state = null;
                if ($check) $state = in_array($r->id, $check['missing'], true) ? 'missing' : (in_array($r->id, $check['mismatch'], true) ? 'size' : 'ok');
                return [
                    'id' => $r->id,
                    'request_id' => $r->request_id,
                    'rq_num' => $rq[$r->request_id] ?? null,
                    'patient' => $names[$r->request_id] ?? null,
                    'file_name' => $r->file_name,
                    'ext' => $r->file_ext,
                    'size' => $r->size,
                    'uploaded_by' => $who[$r->uploaded_by] ?? null,
                    'comment' => $r->comment,
                    'created_at' => $r->created_at ? $r->created_at->toIso8601String() : null,
                    'deleted' => $r->deleted_at !== null,
                    'state' => $state, // null = not checked yet
                    'view_link' => $r->view_link,
                    'download_link' => $r->download_link,
                ];
            })->values(),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage()],
            'checked_at' => $check ? $check['at'] : null,
        ]);
    }

    /** Compare the real storage with the records: missing files, wrong sizes, files nobody knows, unfinished uploads. */
    public function check(Request $request)
    {
        $driver = $request->validate(['storage' => 'required|in:server,s3,onprem'])['storage'];
        abort_unless(BranchContext::seesAll(), 403, 'Checking looks at the whole storage, every branch. Ask the main branch admin or an owner.');
        abort_unless(ScanFileStorage::configured($driver), 409, 'That storage is not set up on this server.');
        $t0 = microtime(true);
        $rows = ScanResults::withoutGlobalScopes()->withTrashed()->where('storage', $driver)->whereNotNull('s3_key')->get(['id', 'request_id', 's3_key', 'size', 'file_name', 'deleted_at']);
        try {
            $list = ScanFileStorage::listObjects($driver);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'The storage could not be listed: ' . mb_substr($e->getMessage(), 0, 200)], 502);
        }
        $missing = $mismatch = $ok = [];
        $okBytes = 0;
        $orphans = $partials = [];
        $storedBytes = 0;
        $skipped = 0;
        if ($list !== null) {
            $stored = [];
            foreach ($list as $o) {
                $stored[$o['key']] = $o;
                $storedBytes += $o['size'];
            }
            foreach ($rows as $r) {
                if ($r->deleted_at) continue;
                $o = $stored[$r->s3_key] ?? null;
                if (!$o) $missing[] = $r;
                elseif ($r->size !== null && (int) $r->size !== (int) $o['size']) $mismatch[] = [$r, $o['size']];
                else {
                    $ok[] = $r->id;
                    $okBytes += $o['size'];
                }
            }
            $known = $rows->pluck('id', 's3_key');
            $activeKeys = array_flip(UploadJob::withoutGlobalScopes()->whereIn('status', UploadJob::ACTIVE)->whereNotNull('remote_ref')->pluck('remote_ref')->all());
            foreach ($list as $o) {
                if (substr($o['key'], -5) === '.part') {
                    $k = substr($o['key'], 0, -5);
                    $partials[] = ['key' => $o['key'], 'size' => $o['size'], 'age_days' => round((time() - $o['mtime']) / 86400, 1), 'active' => isset($activeKeys[$k])];
                } elseif (!isset($known[$o['key']])) {
                    $orphans[] = ['key' => $o['key'], 'size' => $o['size'], 'age_days' => round((time() - $o['mtime']) / 86400, 1)];
                }
            }
        } else {
            // a remote file server cannot be listed: ask about each record (a limited number per check)
            foreach ($rows->where('deleted_at', null)->take(300) as $r) {
                $size = ScanFileStorage::size($driver, $r->s3_key);
                if ($size === null) $missing[] = $r;
                elseif ($r->size !== null && (int) $r->size !== (int) $size) $mismatch[] = [$r, $size];
                else {
                    $ok[] = $r->id;
                    $okBytes += $size;
                }
            }
            $skipped = max(0, $rows->where('deleted_at', null)->count() - 300);
        }
        $shown = array_merge(array_slice($missing, 0, self::CAP), array_map(function ($p) {
            return $p[0];
        }, array_slice($mismatch, 0, self::CAP)));
        $rqNums = ScanRequests::withoutGlobalScopes()->whereIn('id', array_unique(array_map(function ($r) {
            return $r->request_id;
        }, $shown)))->pluck('rq_num', 'id');
        $names = PatientName::forRequests($rqNums->keys());
        $pick = function ($r) use ($rqNums, $names) {
            return ['id' => $r->id, 'request_id' => $r->request_id, 'rq_num' => $rqNums[$r->request_id] ?? null, 'patient' => $names[$r->request_id] ?? null, 'file_name' => $r->file_name, 'key' => $r->s3_key, 'expected' => $r->size];
        };
        $missingOut = array_map($pick, array_slice($missing, 0, self::CAP));
        $mismatchOut = array_map(function ($p) use ($pick) {
            return $pick($p[0]) + ['found' => $p[1]];
        }, array_slice($mismatch, 0, self::CAP));
        $partialBytes = array_sum(array_column($partials, 'size'));
        $summary = [
            'at' => now()->toIso8601String(),
            'ok' => count($ok),
            'missing' => count($missing),
            'mismatch' => count($mismatch),
            'orphans' => count($orphans),
            'partials' => count($partials),
            'listed' => $list !== null,
        ];
        Cache::put('storage_check_' . $driver . '_summary', $summary, now()->addDays(30));
        Cache::put('storage_check_' . $driver . '_ids', ['at' => $summary['at'], 'missing' => array_map(function ($r) { return $r->id; }, $missing), 'mismatch' => array_map(function ($p) { return $p[0]->id; }, $mismatch)], now()->addDays(30));
        FileLog::record('storage_checked', [
            'storage' => $driver,
            'detail' => $summary['ok'] . ' ok, ' . $summary['missing'] . ' missing, ' . $summary['mismatch'] . ' wrong size, ' . $summary['orphans'] . ' unknown files, ' . $summary['partials'] . ' unfinished uploads',
        ]);
        return response()->json([
            'success' => true,
            'storage' => $driver,
            'summary' => $summary,
            'records' => $rows->where('deleted_at', null)->count(),
            'files_in_storage' => $list === null ? null : count($list) - count($partials),
            'bytes_in_storage' => $list === null ? null : $storedBytes - $partialBytes,
            'bytes_ok' => $okBytes,
            'skipped' => $skipped,
            'missing' => $missingOut,
            'mismatch' => $mismatchOut,
            'orphans' => array_slice($orphans, 0, self::CAP),
            'orphans_bytes' => array_sum(array_column($orphans, 'size')),
            'partials' => array_slice($partials, 0, self::CAP),
            'partials_bytes' => $partialBytes,
            'seconds' => round(microtime(true) - $t0, 2),
        ]);
    }

    /** Delete unfinished uploads (.part files) older than N days that no running upload is using. Hosting/clinic server only. */
    /**
     * Move files stored before the shared layout (scan-results/<id>/..., dicom/<id>/...) into <root>/<request number>/.
     * dry_run (default) only lists what would move. Files of a running upload are skipped.
     */
    public function reorganize(Request $request)
    {
        $data = $request->validate(['storage' => 'required|in:server,s3', 'dry_run' => 'nullable|boolean']);
        $driver = $data['storage'];
        $dry = !array_key_exists('dry_run', $data) || (bool) $data['dry_run'];
        abort_unless(ScanFileStorage::configured($driver), 422, 'That storage is not set up.');
        $busy = array_flip(UploadJob::withoutGlobalScopes()->whereIn('status', UploadJob::ACTIVE)->whereNotNull('remote_ref')->pluck('remote_ref')->all());
        $plan = [];
        $skipped = 0;
        $rows = ScanResults::where('storage', $driver)->whereNotNull('s3_key')->orderBy('id')->get(['id', 'request_id', 's3_key', 'file_name', 'size']);
        $taken = [];
        foreach ($rows as $r) {
            $folder = ScanFileStorage::requestFolder((int) $r->request_id) . '/';
            if (strpos($r->s3_key, $folder) === 0) continue; // already in its request folder
            if (isset($busy[$r->s3_key]) || !ScanFileStorage::keyBelongsToRequest((int) $r->request_id, $r->s3_key)) {
                $skipped++;
                continue;
            }
            $sub = strpos($r->s3_key, 'dicom/') === 0 ? 'DICOM' : '';
            $to = ScanFileStorage::newKey((int) $r->request_id, (string) $r->file_name, $sub, $driver, $taken);
            $taken[] = $to;
            $plan[] = ['row' => $r, 'from' => $r->s3_key, 'to' => $to];
        }
        if ($dry) {
            return response()->json(['success' => true, 'dry_run' => true, 'to_move' => count($plan), 'skipped' => $skipped, 'examples' => array_map(function ($p) {
                return ['from' => $p['from'], 'to' => $p['to']];
            }, array_slice($plan, 0, 15))]);
        }
        $moved = 0;
        $failed = [];
        foreach ($plan as $p) {
            $res = ScanFileStorage::move($driver, $p['from'], $p['to']);
            if ($res['ok']) {
                $p['row']->forceFill(['s3_key' => $p['to']])->save();
                $moved++;
                FileLog::record('file_moved', ['request_id' => $p['row']->request_id, 'scan_result_id' => $p['row']->id, 'storage' => $driver, 'file_name' => $p['row']->file_name, 'size' => $p['row']->size, 'detail' => $p['from'] . ' -> ' . $p['to']]);
            } else {
                $failed[] = ['from' => $p['from'], 'message' => $res['message']];
                FileLog::record('file_move_failed', ['request_id' => $p['row']->request_id, 'scan_result_id' => $p['row']->id, 'storage' => $driver, 'file_name' => $p['row']->file_name, 'detail' => $res['message']]);
            }
        }
        Cache::forget('storage_check_' . $driver . '_summary');
        return response()->json(['success' => true, 'dry_run' => false, 'moved' => $moved, 'failed' => $failed, 'skipped' => $skipped]);
    }

    public function cleanPartials(Request $request)
    {
        $data = $request->validate(['days' => 'nullable|integer|min:1|max:365']);
        $days = (int) ($data['days'] ?? 7);
        $list = ScanFileStorage::listObjects('server') ?: [];
        $active = array_flip(UploadJob::withoutGlobalScopes()->whereIn('status', UploadJob::ACTIVE)->whereNotNull('remote_ref')->pluck('remote_ref')->all());
        $n = 0;
        $bytes = 0;
        foreach ($list as $o) {
            if (substr($o['key'], -5) !== '.part' || $o['mtime'] > time() - $days * 86400) continue;
            if (isset($active[substr($o['key'], 0, -5)])) continue;
            if (!in_array(explode('/', $o['key'])[0], ScanFileStorage::storedRoots(), true) || strpos($o['key'], '..') !== false) continue;
            $path = ScanFileStorage::gateway()->path($o['key']);
            if (is_file($path) && @unlink($path)) {
                $n++;
                $bytes += $o['size'];
            }
        }
        FileLog::record('partials_removed', ['storage' => 'server', 'size' => $bytes, 'detail' => $n . ' unfinished upload(s) older than ' . $days . ' day(s) removed']);
        Cache::forget('storage_check_server_summary');
        return response()->json(['success' => true, 'removed' => $n, 'bytes' => $bytes]);
    }
}
