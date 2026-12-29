<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Doctors;
use App\Models\Notifications;
use App\Models\Patient;
use App\Models\PatientDocument;
use App\Models\ScanRequests;
use App\Models\User;
use App\Support\PatientName;
use App\Support\PublicCode;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Role-aware dashboard summary: GET /api/dashboard
 * role_view: admin (SUPER_ADMIN/DEVELOPER/ADMIN) > doctor (DOCTOR) > user (anything else)
 */
class DashboardController extends Controller
{
    const ADMIN_ROLES = ['SUPER_ADMIN', 'DEVELOPER', 'ADMIN'];

    /** status column integer => label */
    const STATUS = [
        1 => 'Dispatched',
        2 => 'Accepted',
        3 => 'Processing',
        4 => 'Done',
        5 => 'Delivered',
        10 => 'Canceled',
        9 => 'Rejected',
    ];

    public function index(Request $request)
    {
        $user = $request->user();
        $view = $user->hasAnyRole(self::ADMIN_ROLES) ? 'admin' : ($user->hasRole('DOCTOR') ? 'doctor' : 'user');
        $scope = $view === 'doctor' ? $user->id : null; // refered_by filter

        $out = [
            'role_view' => $view,
            'generated_at' => Carbon::now()->toIso8601String(),
            'profile' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $user->getRoleNames()->values(),
            ],
            'notifications' => $this->safe('notifications', function () use ($user) {
                return $this->notifications($user->id);
            }, ['unread_count' => 0, 'latest' => []]),
        ];
        if ($view === 'user') {
            return response()->json($out);
        }

        $out['status_counts'] = $this->safe('status_counts', function () use ($scope) {
            return $this->statusCounts($scope);
        }, $this->zeroStatuses());
        $sc = $out['status_counts'];
        $out['requests'] = $this->safe('requests', function () use ($scope, $sc) {
            return $this->requestTotals($scope, $sc);
        }, null);
        $out['series'] = $this->safe('series', function () use ($scope) {
            return ['daily' => $this->dailySeries($scope), 'monthly' => $this->monthlySeries($scope)];
        }, ['daily' => [], 'monthly' => []]);
        $out['recent_requests'] = $this->safe('recent_requests', function () use ($scope) {
            return $this->recentRequests($scope);
        }, []);
        $out['recent_patients'] = $this->safe('recent_patients', function () use ($scope) {
            return $this->recentPatients($scope);
        }, []);
        $out['counts'] = $this->safe('counts', function () use ($scope, $view) {
            $c = ['patients' => $this->patients($scope)->count()];
            if ($view === 'admin') {
                // the admin view is only reachable by SUPER_ADMIN / DEVELOPER / ADMIN, all may see the users count
                $c['doctors'] = Doctors::query()->count();
                $c['users'] = User::query()->count();
                $c['patient_documents'] = PatientDocument::query()->count();
            }
            return $c;
        }, []);

        $out['facts'] = $this->safe('facts', function () use ($scope) {
            return $this->facts($scope);
        }, null);

        if ($view === 'admin') {
            $out['top_doctors'] = $this->safe('top_doctors', function () {
                return $this->topDoctors();
            }, []);
            $out['purposes'] = $this->safe('purposes', function () {
                return $this->purposes();
            }, []);
            $out['needs_attention'] = $this->safe('needs_attention', function () {
                return $this->needsAttention();
            }, []);
        } else {
            $out['pipeline'] = [
                'in_progress' => ($sc['Accepted'] ?? 0) + ($sc['Processing'] ?? 0),
                'ready' => ($sc['Done'] ?? 0) + ($sc['Delivered'] ?? 0),
            ];
        }
        return response()->json($out);
    }

    /** The rows behind a filtered dashboard: GET /api/dashboard/requests?ids=1,2 (a doctor only gets their own). */
    public function rows(Request $request)
    {
        $user = $request->user();
        $admin = $user->hasAnyRole(self::ADMIN_ROLES);
        abort_unless($admin || $user->hasRole('DOCTOR'), 403, 'Not allowed.');
        $ids = array_slice(array_filter(array_map('intval', explode(',', (string) $request->query('ids')))), 0, 30);
        $rows = $this->requestListQuery($admin ? null : $user->id)->whereIn('scan_requests.id', $ids)->orderByDesc('scan_requests.id')->get()
            ->unique('id')->map(function ($r) {
                return $this->mapRequestRow($r);
            })->values();
        return response()->json(['success' => true, 'requests' => $rows]);
    }

    // ------------------------------------------------------------------ helpers

    /**
     * One small row per request of the last 12 months, so the page can filter every chart by every other one at once.
     * rows: [request id, day, status label index, doctor index, patient index, [purpose indexes]]
     */
    private function facts($scope)
    {
        $tz = config('app.clinic_timezone') ?: config('app.timezone');
        $today = Carbon::now($tz);
        $from = $today->copy()->startOfMonth()->subMonthsNoOverflow(11);
        $limit = 20000;
        $raw = $this->reqs($scope)->where('scan_requests.created_at', '>=', $from->copy()->setTimezone(config('app.timezone')))
            ->orderByDesc('scan_requests.id')->limit($limit)
            ->get(['scan_requests.id', 'scan_requests.created_at', 'scan_requests.status', 'scan_requests.refered_by', 'scan_requests.patient_id', 'scan_requests.purpose']);
        $index = ['doctors' => [], 'patients' => [], 'purposes' => []];
        $at = function (string $list, $key) use (&$index) {
            return $index[$list][$key] ?? ($index[$list][$key] = count($index[$list]));
        };
        $statuses = array_values(self::STATUS);
        $rows = [];
        foreach ($raw as $r) {
            $purposes = [];
            foreach ($this->tickedPurposes($r->purpose) as $k) $purposes[] = $at('purposes', $k);
            $status = array_search(self::STATUS[(int) $r->status] ?? null, $statuses, true);
            $rows[] = [
                (int) $r->id, Carbon::parse($r->created_at)->setTimezone($tz)->toDateString(), $status === false ? -1 : $status,
                $r->refered_by ? $at('doctors', (int) $r->refered_by) : -1, $r->patient_id ? $at('patients', $r->patient_id) : -1, $purposes,
            ];
        }
        $users = array_keys($index['doctors']);
        $names = User::withTrashed()->whereIn('id', $users)->pluck('name', 'id');
        $codes = PublicCode::doctorCodes($users);
        return [
            'today' => $today->toDateString(),
            'statuses' => $statuses,
            'doctors' => array_map(function ($id) use ($names, $codes) {
                return ['id' => $id, 'code' => $codes[$id] ?? null, 'name' => $names[$id] ?? ('#' . $id)];
            }, $users),
            'purposes' => array_map(function ($k) {
                return ['key' => (string) $k, 'label' => $this->purposeLabel($k)];
            }, array_keys($index['purposes'])),
            'rows' => $rows,
            'truncated' => count($rows) === $limit,
        ];
    }

    private function tickedPurposes($json): array
    {
        $arr = is_string($json) ? json_decode($json, true) : $json;
        return is_array($arr) ? array_keys(array_filter($arr, function ($v) {
            return $v === true || $v === 1 || $v === '1' || $v === 'true';
        })) : [];
    }

    private function purposeLabel($k): string
    {
        return trim(preg_replace('/(?<=[a-z])(?=[A-Z0-9])/', ' ', str_replace(['_', '-'], ' ', (string) $k)));
    }

    private function safe($name, \Closure $fn, $fallback)
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            Log::warning('Dashboard widget "' . $name . '" failed: ' . $e->getMessage());
            return $fallback;
        }
    }

    /** Base query builder (soft deletes applied), optionally scoped to one doctor. */
    private function reqs($scope)
    {
        $q = ScanRequests::query()->toBase();
        if ($scope) $q->where('scan_requests.refered_by', $scope);
        return $q;
    }

    private function patients($scope)
    {
        $q = Patient::query();
        if ($scope) $q->where('refered_by', $scope);
        return $q;
    }

    private function zeroStatuses()
    {
        return array_fill_keys(array_values(self::STATUS), 0);
    }

    private function statusCounts($scope)
    {
        $rows = $this->reqs($scope)->selectRaw('scan_requests.status as st, COUNT(*) as c')->groupBy('scan_requests.status')->get();
        $out = $this->zeroStatuses();
        foreach ($rows as $r) {
            $label = self::STATUS[(int) $r->st] ?? null;
            if ($label) $out[$label] += (int) $r->c;
        }
        return $out;
    }

    private function countBetween($scope, Carbon $from, Carbon $to)
    {
        return $this->reqs($scope)->where('scan_requests.created_at', '>=', $from)->where('scan_requests.created_at', '<', $to)->count();
    }

    private function trend($current, $previous)
    {
        return [
            'current' => $current,
            'previous' => $previous,
            'change_pct' => $previous > 0 ? round((($current - $previous) / $previous) * 100, 1) : null,
        ];
    }

    private function requestTotals($scope, array $sc)
    {
        $now = Carbon::now();
        $today = $now->copy()->startOfDay();
        $tomorrow = $today->copy()->addDay();
        $d7 = $today->copy()->subDays(6);
        $d7prev = $d7->copy()->subDays(7);
        $m = $now->copy()->startOfMonth();
        $mprev = $m->copy()->subMonthNoOverflow();
        // previous month compared over the same elapsed span
        $mprevEnd = $mprev->copy()->addSeconds(max(0, (int) $m->diffInSeconds($now, true)));
        if ($mprevEnd->gt($m)) $mprevEnd = $m->copy();

        return [
            'total' => array_sum($sc),
            'today' => $this->trend($this->countBetween($scope, $today, $tomorrow), $this->countBetween($scope, $today->copy()->subDay(), $today)),
            'last_7_days' => $this->trend($this->countBetween($scope, $d7, $tomorrow), $this->countBetween($scope, $d7prev, $d7)),
            'this_month' => $this->trend($this->countBetween($scope, $m, $tomorrow), $this->countBetween($scope, $mprev, $mprevEnd)),
            'awaiting_action' => $sc['Dispatched'] ?? 0,
            'delivered' => $sc['Delivered'] ?? 0,
        ];
    }

    private function dailySeries($scope)
    {
        $start = Carbon::now()->startOfDay()->subDays(29);
        $rows = $this->reqs($scope)->where('scan_requests.created_at', '>=', $start)
            ->selectRaw('DATE(scan_requests.created_at) as d, COUNT(*) as c')->groupBy('d')->pluck('c', 'd');
        $out = [];
        for ($i = 0; $i < 30; $i++) {
            $d = $start->copy()->addDays($i)->toDateString();
            $out[] = ['date' => $d, 'count' => (int) ($rows[$d] ?? 0)];
        }
        return $out;
    }

    private function monthlySeries($scope)
    {
        $start = Carbon::now()->startOfMonth()->subMonthsNoOverflow(11);
        $rows = $this->reqs($scope)->where('scan_requests.created_at', '>=', $start)
            ->selectRaw("DATE_FORMAT(scan_requests.created_at, '%Y-%m') as m, COUNT(*) as c")->groupBy('m')->pluck('c', 'm');
        $out = [];
        for ($i = 0; $i < 12; $i++) {
            $m = $start->copy()->addMonthsNoOverflow($i)->format('Y-m');
            $out[] = ['month' => $m, 'count' => (int) ($rows[$m] ?? 0)];
        }
        return $out;
    }

    private function statusLabel($v)
    {
        return self::STATUS[(int) $v] ?? 'Unknown';
    }

    private function mapRequestRow($r)
    {
        return [
            'id' => $r->id,
            'rq_num' => $r->rq_num,
            'patient_id' => $r->patient_id,
            'patient_code' => $r->patient_code,
            'patient_name' => PatientName::display($r->patient_ar, $r->patient_en),
            'doctor_id' => $r->refered_by,
            'doctor_code' => $r->doctor_code,
            'doctor_name' => $r->doctor_name,
            'status' => $this->statusLabel($r->status),
            'created_at' => $r->created_at ? Carbon::parse($r->created_at)->toIso8601String() : null,
        ];
    }

    private function requestListQuery($scope)
    {
        return $this->reqs($scope)
            ->leftJoin('patients', 'patients.id', '=', 'scan_requests.patient_id')
            ->leftJoin('users', 'users.id', '=', 'scan_requests.refered_by')
            ->leftJoin('doctors', 'doctors.user_id', '=', 'scan_requests.refered_by')
            ->select('scan_requests.id', 'scan_requests.rq_num', 'scan_requests.patient_id', 'scan_requests.refered_by',
                'scan_requests.status', 'scan_requests.created_at',
                'patients.id as patient_code', 'doctors.id as doctor_code', 'patients.name_en as patient_en', 'patients.name_ar as patient_ar', 'users.name as doctor_name');
    }

    private function recentRequests($scope)
    {
        return $this->requestListQuery($scope)->orderByDesc('scan_requests.id')->limit(8)->get()
            ->map(function ($r) {
                return $this->mapRequestRow($r);
            })->values();
    }

    private function needsAttention()
    {
        return $this->requestListQuery(null)->where('scan_requests.status', 1)
            ->where('scan_requests.created_at', '<', Carbon::now()->subHours(24))
            ->orderBy('scan_requests.created_at')->limit(8)->get()
            ->map(function ($r) {
                $row = $this->mapRequestRow($r);
                $row['hours_waiting'] = $r->created_at ? Carbon::parse($r->created_at)->diffInHours(Carbon::now()) : null;
                return $row;
            })->values();
    }

    private function recentPatients($scope)
    {
        return $this->patients($scope)->select('id', 'name_en', 'name_ar', 'created_at')
            ->orderByDesc('created_at')->orderByDesc('id')->limit(5)->get()
            ->map(function ($p) {
                return [
                    'id' => $p->id,
                    'code' => $p->code,
                    'name' => $p->display_name,
                    'name_en' => $p->name_en,
                    'name_ar' => $p->name_ar,
                    'created_at' => $p->created_at ? $p->created_at->toIso8601String() : null,
                ];
            })->values();
    }

    private function topDoctors()
    {
        return $this->reqs(null)
            ->leftJoin('users', 'users.id', '=', 'scan_requests.refered_by')
            ->selectRaw('scan_requests.refered_by as id, users.name as name, COUNT(*) as c')
            ->groupBy('scan_requests.refered_by', 'users.name')
            ->orderByDesc('c')->limit(5)->get()
            ->pipe(function ($rows) {
                $codes = PublicCode::doctorCodes($rows->pluck('id'));
                return $rows->each(function ($r) use ($codes) { $r->code = $codes[$r->id] ?? null; });
            })
            ->map(function ($r) {
                return ['id' => $r->id, 'code' => $r->code, 'name' => $r->name ?: ('#' . $r->id), 'count' => (int) $r->c];
            })->values();
    }

    /** purpose column is a JSON map {PurposeKey: bool}; count truthy keys over the last 12 months. */
    private function purposes()
    {
        $raw = $this->reqs(null)->where('scan_requests.created_at', '>=', Carbon::now()->subMonths(12))
            ->orderByDesc('scan_requests.id')->limit(5000)->pluck('scan_requests.purpose');
        $counts = [];
        foreach ($raw as $json) {
            foreach ($this->tickedPurposes($json) as $k) $counts[$k] = ($counts[$k] ?? 0) + 1;
        }
        arsort($counts);
        $out = [];
        foreach (array_slice($counts, 0, 8, true) as $k => $c) {
            $out[] = ['key' => (string) $k, 'label' => $this->purposeLabel($k), 'count' => $c];
        }
        return $out;
    }

    private function notifications($userId)
    {
        $unread = Notifications::where('user_id', $userId)->whereNull('read_at')->count();
        $latest = Notifications::where('user_id', $userId)->orderByDesc('id')->limit(5)->get()->map(function ($n) {
            $more = is_array($n->more_details) ? $n->more_details : [];
            return [
                'id' => $n->id,
                'title' => $n->name,
                'body' => $n->details,
                'type' => $more['type'] ?? 'system',
                'link' => $more['link'] ?? null,
                'request_id' => $more['request_id'] ?? null,
                'rq_num' => $more['rq_num'] ?? null,
                'patient' => $more['patient'] ?? null,
                'read' => $n->read_at !== null,
                'created_at' => $n->created_at ? $n->created_at->toIso8601String() : null,
            ];
        })->values();
        return ['unread_count' => $unread, 'latest' => $latest];
    }
}
