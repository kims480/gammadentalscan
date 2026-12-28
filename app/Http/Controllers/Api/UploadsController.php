<?php

namespace App\Http\Controllers\Api;

use App\Branches\BranchContext;
use App\Http\Controllers\Controller;
use App\Models\ScanRequests;
use App\Models\ScanResults;
use App\Models\UploadJob;
use App\Services\ScanFileStorage;
use App\Services\UploadJobs;
use App\Sync\ClinicFiles;
use App\Sync\FilePusher;
use App\Support\PatientName;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Upload destinations and the Upload monitor.
 *  - read (list, summary): SUPER_ADMIN, DEVELOPER, ADMIN, RADIOLOGIST (a branch sees its own branch)
 *  - manage (destinations, report a browser upload, retry, cancel, push now): SUPER_ADMIN, DEVELOPER, ADMIN
 */
class UploadsController extends Controller
{
    const LABELS = ['clinic' => 'Clinic file server', 'gdrive' => 'Google Drive', 's3' => 'Amazon S3', 'server' => 'Hosting server', 'onprem' => 'On-premises file server', 'cloud' => 'Online storage'];

    public function __construct()
    {
        $this->middleware('role:SUPER_ADMIN|DEVELOPER|ADMIN|RADIOLOGIST')->only(['index', 'summary']);
        $this->middleware('role:SUPER_ADMIN|DEVELOPER|ADMIN')->except(['index', 'summary']);
    }

    /* ---------------------------------------------------------------- destinations */

    public function destinations()
    {
        $clinic = ClinicFiles::isClinic();
        $out = ['success' => true, 'role' => config('sync.role'), 'clinic' => $clinic, 'save_to' => [], 'default_save_to' => null, 'copy_to' => [], 'default_copy_to' => 'none', 'cloud_checked' => true];
        if ($clinic) {
            $out['save_to'][] = $this->opt('clinic', 'The clinic file server, on this PC. Works without the internet.');
            $out['default_save_to'] = 'clinic';
            $caps = $this->cloudCaps();
            $out['cloud_checked'] = $caps !== null && !empty($caps['fresh']);
            $out['copy_to'][] = ['value' => 'none', 'label' => 'Do not copy'];
            if ($this->gdriveServiceAccount()) $out['copy_to'][] = $this->opt('gdrive', 'Copied from this PC with the clinic\'s Google service account.');
            if ($caps === null || !empty($caps['s3'])) $out['copy_to'][] = $this->opt('s3', 'Copied through the online server.') + ['verified' => $caps !== null];
            $out['copy_to'][] = $this->opt('server', 'Copied to the online hosting server.');
            $default = ClinicFiles::defaultTarget();
            // never chosen by anyone: Google Drive is the first choice when this PC has its own Drive account
            try {
                $never = \App\Models\AppSetting::read('sync_push_target', null) === null;
            } catch (\Throwable $e) {
                $never = false;
            }
            if ($never && $this->gdriveServiceAccount()) $default = 'gdrive';
            if ($default === 'cloud') $default = $caps && in_array($caps['driver'] ?? '', ['s3', 'server'], true) ? $caps['driver'] : 'none';
            $values = array_column($out['copy_to'], 'value');
            $out['default_copy_to'] = $default && in_array($default, $values, true) ? $default : 'none';
            return response()->json($out);
        }
        $driver = ScanFileStorage::driver();
        if (config('services.google_drive.client_id') || $driver === 'gdrive') $out['save_to'][] = $this->opt('gdrive', 'Uploaded from this browser with your Google sign-in.');
        if (ScanFileStorage::s3Configured()) $out['save_to'][] = $this->opt('s3', 'Uploaded from this browser to the S3 bucket.');
        $out['save_to'][] = $this->opt('server', 'Uploaded to the hosting server folder.');
        if (ScanFileStorage::configured('onprem')) $out['save_to'][] = $this->opt('onprem', 'Uploaded to the on-premises file server.') + ['reachable' => $this->onpremReachable()];
        $values = array_column($out['save_to'], 'value');
        $out['default_save_to'] = in_array($driver, $values, true) ? $driver : $values[0];
        return response()->json($out);
    }

    /** Can this server reach the on-premises file server right now? Any answer from it counts; remembered for 30 seconds. */
    private function onpremReachable(): bool
    {
        return Cache::remember('onprem_reachable', 30, function () {
            try {
                Http::timeout(3)->connectTimeout(2)->get((string) config('services.scan_files.onprem_url'));
                return true;
            } catch (\Throwable $e) {
                return false;
            }
        });
    }

    private function opt(string $v, string $hint): array
    {
        return ['value' => $v, 'label' => self::LABELS[$v], 'hint' => $hint];
    }

    private function gdriveServiceAccount(): bool
    {
        $p = config('sync.files.gdrive_credentials');
        return $p && is_file($p) && config('sync.files.gdrive_folder');
    }

    /** What the online server can store (asked over the signed sync channel; remembered for a while). null = never reached. */
    private function cloudCaps(): ?array
    {
        if ($c = Cache::get('sync_cloud_dests')) return $c + ['fresh' => true];
        try {
            $json = json_encode(new \stdClass());
            $t = (string) time();
            $res = Http::timeout(4)->withHeaders([
                'X-Sync-Time' => $t,
                'X-Sync-Signature' => \App\Sync\Signature::make((string) config('sync.secret'), $t, $json),
                'Accept' => 'application/json',
            ])->withBody($json, 'application/json')->post(rtrim((string) config('sync.remote_url'), '/') . '/api/sync/files/destinations');
            if ($res->successful() && $res->json('success')) {
                $caps = ['s3' => (bool) $res->json('s3'), 'driver' => (string) $res->json('driver')];
                Cache::put('sync_cloud_dests', $caps, 600);
                Cache::put('sync_cloud_dests_last', $caps, 86400 * 30);
                return $caps + ['fresh' => true];
            }
        } catch (\Throwable $e) {
            // offline: fall through to the last answer we remember
        }
        $last = Cache::get('sync_cloud_dests_last');
        return $last ? $last + ['fresh' => false] : null;
    }

    /* ---------------------------------------------------------------- monitor: read */

    private function scoped(Request $request)
    {
        $q = UploadJob::query();
        // owners can narrow to one branch; staff of a branch are already limited by the model's branch scope
        if ($request->filled('branch') && BranchContext::seesAll() && ctype_digit((string) $request->input('branch'))) {
            $q->where('upload_jobs.branch_id', (int) $request->input('branch'));
        }
        return $q;
    }

    public function index(Request $request)
    {
        UploadJobs::reapStale();
        $q = $this->scoped($request)->with(['branch:id,code,name', 'scanRequest:id,rq_num,patient_id', 'scanRequest.patient:id,name_ar,name_en', 'creator:id,name']);
        if ($s = $request->input('status')) {
            $list = $s === 'active' ? UploadJob::ACTIVE : array_intersect(explode(',', (string) $s), UploadJob::STATUSES);
            if ($s === 'waiting') $list = ['queued', 'waiting_network'];
            $q->whereIn('status', $list ?: ['none']);
        }
        if ($d = $request->input('destination')) $q->whereIn('destination', explode(',', (string) $d));
        if (in_array($request->input('kind'), ['upload', 'push'], true)) $q->where('kind', $request->input('kind'));
        if ($r = $request->input('request')) {
            $r = trim((string) $r);
            ctype_digit($r) ? $q->where('scan_request_id', (int) $r) : $q->whereIn('scan_request_id', ScanRequests::where('rq_num', $r)->select('id'));
        }
        if ($f = $request->input('from')) $q->where('upload_jobs.created_at', '>=', $this->day($f, false));
        if ($t = $request->input('to')) $q->where('upload_jobs.created_at', '<=', $this->day($t, true));
        if ($term = trim((string) $request->input('q'))) {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $term) . '%';
            $q->where(function ($w) use ($like) {
                $w->where('file_name', 'like', $like)->orWhereIn('scan_request_id', ScanRequests::where('rq_num', 'like', $like)->select('id'))->orWhereIn('scan_request_id', PatientName::requestIdsLike($like));
            });
        }
        $per = min(100, max(5, (int) $request->input('per_page', 25)));
        $page = $q->orderByDesc('upload_jobs.id')->paginate($per);
        $beats = UploadJobs::beats($page->pluck('id')->all());
        return response()->json([
            'success' => true,
            'data' => $page->getCollection()->map(function ($j) use ($beats) {
                return UploadJobs::view($j, $beats[$j->id] ?? null);
            })->values(),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage()],
            'server' => ['role' => config('sync.role'), 'clinic' => ClinicFiles::isClinic(), 'can_manage' => $this->canManage()],
        ]);
    }

    private function day(string $v, bool $end): string
    {
        try {
            $c = \Carbon\Carbon::parse($v);
        } catch (\Throwable $e) {
            $c = now();
        }
        return ($end ? $c->endOfDay() : $c->startOfDay())->toDateTimeString();
    }

    private function canManage(): bool
    {
        $u = BranchContext::user();
        return (bool) ($u && $u->hasAnyRole(['SUPER_ADMIN', 'DEVELOPER', 'ADMIN']));
    }

    public function summary(Request $request)
    {
        UploadJobs::reapStale();
        $since = now()->subDays(30);
        $rows = $this->scoped($request)->where('upload_jobs.created_at', '>=', $since)
            ->selectRaw('status, destination, kind, COUNT(*) AS n, COALESCE(SUM(size), 0) AS bytes')
            ->groupBy('status', 'destination', 'kind')->get();
        $by = array_fill_keys(UploadJob::STATUSES, 0);
        $dest = [];
        $bytes = 0;
        foreach ($rows as $r) {
            $by[$r->status] += (int) $r->n;
            $d = &$dest[$r->destination];
            $d = $d ?: ['active' => 0, 'completed' => 0, 'failed' => 0];
            if (in_array($r->status, UploadJob::ACTIVE, true)) { $d['active'] += (int) $r->n; $bytes += (int) $r->bytes; }
            elseif ($r->status === 'completed') $d['completed'] += (int) $r->n;
            elseif ($r->status === 'failed') $d['failed'] += (int) $r->n;
            unset($d);
        }
        $today = $this->scoped($request)->where('status', 'completed')->where('finished_at', '>=', now()->startOfDay())->count();
        $doneBytes = (int) DB::table('upload_progress')->whereIn('job_id', $this->scoped($request)->whereIn('status', UploadJob::ACTIVE)->select('upload_jobs.id'))->sum('bytes_done');
        return response()->json([
            'success' => true,
            'by_status' => $by,
            'by_destination' => $dest,
            'uploading' => $by['uploading'],
            'waiting' => $by['queued'] + $by['waiting_network'],
            'active' => $by['uploading'] + $by['queued'] + $by['waiting_network'],
            'completed_today' => $today,
            'failed' => $by['failed'],
            'bytes_active' => $bytes,
            'bytes_done_active' => $doneBytes,
            'window_days' => 30,
        ]);
    }

    /* ---------------------------------------------------------------- browser reports */

    public function store(Request $request)
    {
        $data = $request->validate([
            'request_id' => 'required|integer',
            'destination' => 'required|in:' . implode(',', UploadJob::DESTINATIONS),
            'files' => 'required|array|min:1|max:50',
            'files.*.name' => 'required|string|max:255',
            'files.*.size' => 'nullable|integer|min:0',
            'files.*.type' => 'nullable|string|max:150',
            'scan_result_id' => 'nullable|integer', // "Copy to Google Drive": the file this transfer copies
        ]);
        $req = ScanRequests::find($data['request_id']);
        abort_unless($req, 404, 'Request not found.');
        $dest = $data['destination'];
        // a branch PC saves to its own file server only; the one exception is a browser copy of a stored file to Google Drive
        $browserCopy = !empty($data['scan_result_id']) && $dest === 'gdrive';
        if (ClinicFiles::isClinic() ? ($dest !== 'clinic' && !$browserCopy) : ($dest === 'clinic' || ($dest === 's3' && !ScanFileStorage::s3Configured()) || ($dest === 'onprem' && !ScanFileStorage::configured('onprem')))) {
            return response()->json(['success' => false, 'message' => ($dest === 'clinic' ? 'This is not a clinic file server.' : 'That destination is not available on this server.')], 422);
        }
        $copyOf = null;
        if (!empty($data['scan_result_id'])) {
            $copyOf = ScanResults::where('request_id', $req->id)->find($data['scan_result_id']);
            abort_unless($copyOf, 404, 'File not found.');
            if (($copyOf->storage ?: 'gdrive') === 'gdrive' || $dest !== 'gdrive' || count($data['files']) !== 1) {
                return response()->json(['success' => false, 'message' => 'A copy to Google Drive needs a file that is stored somewhere else.'], 422);
            }
        }
        $jobs = [];
        foreach ($data['files'] as $f) {
            $jobs[] = UploadJobs::create([
                'scan_request_id' => $req->id,
                'scan_result_id' => $copyOf ? $copyOf->id : null,
                'branch_id' => $req->branch_id,
                'file_name' => $f['name'],
                'size' => $f['size'] ?? null,
                'mime' => $f['type'] ?? null,
                'kind' => 'upload',
                'destination' => $dest,
            ]);
        }
        return response()->json(['success' => true, 'jobs' => array_map(function ($j) {
            return UploadJobs::view($j);
        }, $jobs)], 201);
    }

    private function job($id): UploadJob
    {
        return UploadJob::findOrFail($id); // the branch scope hides other branches' jobs
    }

    /** The browser says how a transfer is going. Terminal states stay terminal until a retry. */
    public function update(Request $request, $id)
    {
        $job = $this->job($id);
        $data = $request->validate([
            'status' => 'required|in:uploading,waiting_network,completed,failed,canceled',
            'error' => 'nullable|string|max:500',
            'remote_ref' => 'nullable|string|max:500',
            'bytes_done' => 'nullable|integer|min:0',
            'scan_result_id' => 'nullable|integer',
        ]);
        abort_unless($job->kind === 'upload' && $job->origin === UploadJobs::origin(), 409, 'This transfer is reported by the page that started it.');
        if (!$job->isActive()) {
            return response()->json(['success' => true, 'canceled' => $job->status === 'canceled', 'job' => UploadJobs::view($job)]);
        }
        $extra = [];
        if (!empty($data['remote_ref'])) $extra['remote_ref'] = $data['remote_ref'];
        if (!empty($data['scan_result_id']) && ScanResults::where('id', $data['scan_result_id'])->where('request_id', $job->scan_request_id)->exists()) {
            $extra['scan_result_id'] = (int) $data['scan_result_id'];
        }
        switch ($data['status']) {
            case 'uploading':
                UploadJobs::start($job, $extra);
                if (isset($data['bytes_done'])) UploadJobs::progress($job, (int) $data['bytes_done']);
                break;
            case 'completed':
                UploadJobs::complete($job, $extra);
                break;
            case 'failed':
                UploadJobs::fail($job, $data['error'] ?? 'The upload failed.');
                break;
            case 'waiting_network':
                UploadJobs::waitForNetwork($job, $data['error'] ?? 'No connection.');
                break;
            case 'canceled':
                UploadJobs::cancel($job);
                break;
        }
        return response()->json(['success' => true, 'canceled' => $job->status === 'canceled', 'job' => UploadJobs::view($job->refresh())]);
    }

    /** Live bytes. Never writes to the synced table. The answer tells the browser if somebody pressed Cancel. */
    public function progress(Request $request, $id)
    {
        $job = $this->job($id);
        $bytes = max(0, (int) $request->input('bytes_done'));
        abort_unless($job->kind === 'upload' && $job->origin === UploadJobs::origin(), 409, 'This transfer is reported by the page that started it.');
        if (!$job->isActive()) {
            return response()->json(['success' => true, 'cancel' => $job->status === 'canceled']);
        }
        return response()->json(['success' => true, 'cancel' => UploadJobs::progress($job, $bytes)]);
    }

    /* ---------------------------------------------------------------- monitor: actions */

    /** A clinic's push can only be steered on the clinic PC that runs it; the cloud only sees its state. */
    private function mine(UploadJob $job)
    {
        abort_unless($job->origin === UploadJobs::origin(), 409, 'This transfer runs on the clinic PC. Open the Upload monitor from the branch PC address to retry, cancel or push it.');
    }

    public function retry(Request $request, $id)
    {
        $job = $this->job($id);
        $this->mine($job);
        if (!in_array($job->status, ['failed', 'canceled', 'waiting_network', 'queued'], true)) {
            return response()->json(['success' => false, 'message' => 'Only a failed, canceled or waiting transfer can be retried.'], 409);
        }
        if ($job->kind === 'push') {
            $row = ScanResults::whereNotNull('clinic_key')->find($job->scan_result_id);
            if (!$row) return response()->json(['success' => false, 'message' => 'The file is no longer on this clinic server.'], 404);
            if ($row->pushed_at) return response()->json(['success' => false, 'message' => 'This file is already online.'], 409);
            $row->forceFill(['push_to_cloud' => 1, 'push_target' => $job->destination, 'push_error' => null])->save();
            UploadJobs::requeue($job);
        } else {
            // a browser upload: the page that still has the file starts it again. The attempt is counted when it ends (failed or arrived).
            UploadJobs::requeue($job);
        }
        return response()->json(['success' => true, 'job' => UploadJobs::view($job->refresh())]);
    }

    public function cancel(Request $request, $id)
    {
        $job = $this->job($id);
        if (!$job->isActive() && $job->status !== 'failed') {
            return response()->json(['success' => false, 'message' => 'This transfer is already finished.'], 409);
        }
        if ($job->kind === 'push') {
            $this->mine($job);
            // stop it for good: the file stays on the clinic server and is not queued again
            ScanResults::where('id', $job->scan_result_id)->whereNull('pushed_at')->update(['push_to_cloud' => 0, 'push_target' => null]);
        }
        UploadJobs::cancel($job);
        return response()->json(['success' => true, 'job' => UploadJobs::view($job->refresh())]);
    }

    public function pushNow(Request $request, $id)
    {
        $job = $this->job($id);
        if ($job->kind !== 'push') {
            return response()->json(['success' => false, 'message' => 'Only a copy to the cloud can be pushed.'], 422);
        }
        $this->mine($job);
        abort_unless(ClinicFiles::isClinic(), 404);
        if ($job->status === 'uploading') return response()->json(['success' => false, 'message' => 'It is being sent right now.'], 409);
        if ($job->status === 'completed') return response()->json(['success' => false, 'message' => 'It is already online.'], 409);
        @set_time_limit(0);
        ignore_user_abort(true);
        UploadJobs::requeue($job);
        $result = (new FilePusher())->runJob($job);
        return response()->json(['success' => true, 'result' => $result, 'job' => UploadJobs::view($job->refresh())]);
    }
}
