<?php

namespace App\Http\Controllers\Api;

use App\Branches\BranchContext;
use App\Http\Controllers\Controller;
use App\Models\FileEvent;
use App\Models\ScanRequests;
use App\Services\FileLog;
use App\Support\PatientName;
use Illuminate\Http\Request;

/**
 * The file activity log (read only): who did what to which file, when and from where.
 * SUPER_ADMIN, DEVELOPER and ADMIN; a branch's staff see their own branch (the model's branch scope), owners can narrow to one.
 */
class FileLogController extends Controller
{
    public function __construct()
    {
        $this->middleware('role:SUPER_ADMIN|DEVELOPER|ADMIN');
    }

    public function events()
    {
        return response()->json(['success' => true, 'events' => FileLog::EVENTS]);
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

    public function index(Request $request)
    {
        $q = FileEvent::query()->with(['user:id,name', 'branch:id,code']);
        if ($request->filled('branch') && BranchContext::seesAll() && ctype_digit((string) $request->input('branch'))) {
            $q->where('file_events.branch_id', (int) $request->input('branch'));
        }
        if ($e = $request->input('event')) {
            $q->whereIn('event', array_values(array_intersect(explode(',', (string) $e), array_keys(FileLog::EVENTS))) ?: ['none']);
        }
        if ($g = $request->input('group')) {
            $groups = [
                'uploads' => 'upload_%',
                'cloud' => 'cloud_copy_%',
                'files' => 'file_%',
                'storage' => ['storage_checked', 'partials_removed', 'storage_settings_changed', 'storage_settings_tested'],
            ];
            if (isset($groups[$g])) {
                is_array($groups[$g]) ? $q->whereIn('event', $groups[$g]) : $q->where('event', 'like', $groups[$g]);
            }
        }
        if ($r = trim((string) $request->input('request'))) {
            ctype_digit($r) ? $q->where('request_id', (int) $r) : $q->whereIn('request_id', ScanRequests::withoutGlobalScopes()->where('rq_num', $r)->select('id'));
        }
        foreach (['job' => 'upload_job_id', 'result' => 'scan_result_id', 'user' => 'user_id'] as $param => $col) {
            if ($request->filled($param) && ctype_digit((string) $request->input($param))) $q->where($col, (int) $request->input($param));
        }
        if ($s = $request->input('storage')) $q->where('storage', $s);
        if ($f = $request->input('from')) $q->where('file_events.created_at', '>=', $this->day($f, false));
        if ($t = $request->input('to')) $q->where('file_events.created_at', '<=', $this->day($t, true));
        if ($term = trim((string) $request->input('q'))) {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $term) . '%';
            $q->where(function ($w) use ($like) {
                $w->where('file_name', 'like', $like)->orWhere('detail', 'like', $like)
                    ->orWhereIn('request_id', ScanRequests::withoutGlobalScopes()->where('rq_num', 'like', $like)->select('id'))
                    ->orWhereIn('request_id', PatientName::requestIdsLike($like));
            });
        }
        $per = min(100, max(10, (int) $request->input('per_page', 25)));
        $page = $q->orderByDesc('file_events.id')->paginate($per);
        $rq = ScanRequests::withoutGlobalScopes()->whereIn('id', $page->pluck('request_id')->filter()->unique()->all())->pluck('rq_num', 'id');
        $names = PatientName::forRequests($page->pluck('request_id'));
        return response()->json([
            'success' => true,
            'data' => $page->getCollection()->map(function ($e) use ($rq, $names) {
                return [
                    'id' => $e->id,
                    'event' => $e->event,
                    'label' => FileLog::EVENTS[$e->event] ?? $e->event,
                    'request_id' => $e->request_id,
                    'rq_num' => $e->request_id ? ($rq[$e->request_id] ?? null) : null,
                    'patient' => $names[$e->request_id] ?? null,
                    'scan_result_id' => $e->scan_result_id,
                    'upload_job_id' => $e->upload_job_id,
                    'file_name' => $e->file_name,
                    'size' => $e->size,
                    'storage' => $e->storage,
                    'detail' => $e->detail,
                    'user' => $e->user ? $e->user->name : ($e->origin === 'clinic' || $e->device === 'background job' ? 'System' : null),
                    'branch' => $e->branch ? $e->branch->code : null,
                    'ip' => $e->ip,
                    'device' => $e->device,
                    'origin' => $e->origin,
                    'at' => $e->created_at ? $e->created_at->toIso8601String() : null,
                ];
            })->values(),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage()],
        ]);
    }
}
