<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Doctors;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;

class DoctorsController extends Controller
{
    public function __construct()
    {
        # code...
        
        $this->middleware('role:SUPER_ADMIN|DEVELOPER|ADMIN')->only(['index', 'show']);
        // $this->middleware('auth:api'); //, ['except' => ['login', 'signin', 'signup']]
    }

    private function canManage(Request $request)
    {
        $user = $request->user();
        return $user && $user->hasAnyRole(['SUPER_ADMIN', 'DEVELOPER']);
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $doctors = Doctors::get()->each->makeVisible(['created_at', 'user_id']);
        return response()->json(['doctors' => $doctors], 200);
    }

    /**
     * Store a newly created doctor (user + role + doctor row).
     */
    public function store(Request $request)
    {
        if (!$this->canManage($request)) {
            return response()->json(['success' => false, 'Message' => 'Unauthorized'], 403);
        }
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'name_ar' => 'nullable|string|max:255',
            'email' => 'required|email|unique:users,email',
            'phone' => 'required|string|max:50',
            'whatsapp' => 'nullable|string|max:50',
            'password' => 'required|string|min:8',
            'confirm_password' => 'required|same:password',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'Message' => 'Validation failed', 'errors' => $validator->errors()], 422);
        }
        $active = $request->has('active') ? (int) filter_var($request->input('active'), FILTER_VALIDATE_BOOLEAN) : 1;

        $doctor = DB::transaction(function () use ($request, $active) {
            $user = new User();
            $user->name = $request->name;
            $user->email = $request->email;
            $user->password = $request->password; // hashed by mutator
            $user->phone = $request->phone;
            $user->whatsapp = $request->whatsapp;
            $user->active = $active;
            $user->email_verified_at = now();
            $user->save();
            $user->assignRole('DOCTOR');
            return Doctors::create([
                'user_id' => $user->id,
                'name' => $request->name,
                'name_ar' => $request->name_ar,
                'active' => $active,
            ]);
        });

        return response()->json(['success' => true, 'Message' => 'Doctor Registered Successfully', 'doctor' => $doctor], 201);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $doctor = Doctors::find($id);

        return response()->json(['doctor' => $doctor], 200);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function patients($id)
    {
        $doctor = Doctors::withoutGlobalScope('active')->find($id);
        if (is_object($doctor)) {
            $patients = $doctor->patients;

            if (is_object($patients)) {
                return response()->json(['doctor_id' => $doctor->id, 'doctor_name' => $doctor->name, 'patients' => $patients], 200);
            } else {
                return response()->json(['doctor_id' => $doctor->id, 'doctor_name' => $doctor->name, 'patients' => []], 200);
            }
        } else {
            return response()->json(['doctor' => 'No Such doctor in our Database', 'message' => 'No Such doctor in our Database', 'patients' => []], 404);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        if (!$this->canManage($request)) {
            return response()->json(['success' => false, 'Message' => 'Unauthorized'], 403);
        }
        $doctor = Doctors::withoutGlobalScope('active')->find($id);
        if (!$doctor) {
            return response()->json(['success' => false, 'Message' => 'Doctor not found'], 404);
        }
        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|required|string|max:255',
            'name_ar' => 'nullable|string|max:255',
            'whatsapp' => 'nullable|string|max:50',
            'active' => 'sometimes',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'Message' => 'Validation failed', 'errors' => $validator->errors()], 422);
        }
        $data = $request->only(['name', 'name_ar', 'whatsapp']);
        if ($request->has('active')) {
            $data['active'] = (int) filter_var($request->input('active'), FILTER_VALIDATE_BOOLEAN);
        }
        // the doctors table has no whatsapp column: it lives on the linked user only
        $doctor->update(array_diff_key($data, ['whatsapp' => true]));
        if ($doctor->user) {
            $doctor->user->update(array_intersect_key($data, array_flip(['name', 'whatsapp', 'active'])));
        }
        return response()->json(['success' => true, 'Message' => 'Doctor updated successfully', 'doctor' => $doctor], 200);
    }

    /**
     * Deactivate the doctor (patients reference doctors, so no hard delete).
     */
    public function destroy(Request $request, $id)
    {
        if (!$this->canManage($request)) {
            return response()->json(['success' => false, 'Message' => 'Unauthorized'], 403);
        }
        $doctor = Doctors::withoutGlobalScope('active')->find($id);
        if (!$doctor) {
            return response()->json(['success' => false, 'Message' => 'Doctor not found'], 404);
        }
        DB::transaction(function () use ($doctor) {
            $doctor->active = 0;
            $doctor->save();
            if ($doctor->user) {
                $doctor->user->active = 0;
                $doctor->user->save();
            }
        });
        return response()->json(['success' => true, 'Message' => 'Doctor deactivated successfully'], 200);
    }

    /**
     * Full profile of one doctor (admin roles only): doctor + user + stats + series + patients + requests.
     * Everything is scoped strictly by refered_by = doctors.user_id.
     */
    public function profile(Request $request, $id)
    {
        $me = $request->user();
        if (!$me || !$me->hasAnyRole(['SUPER_ADMIN', 'DEVELOPER', 'ADMIN'])) {
            return response()->json(['success' => false, 'Message' => 'Unauthorized'], 403);
        }
        $doctor = Doctors::withoutGlobalScopes()->find($id);
        if (!$doctor) {
            return response()->json(['success' => false, 'Message' => 'Doctor not found'], 404);
        }
        $uid = $doctor->user_id;
        $user = $uid ? User::withoutGlobalScopes()->find($uid) : null;

        $lastLogin = null;
        try {
            if ($user) {
                $lastLogin = DB::table('personal_access_tokens')
                    ->where('tokenable_id', $user->id)
                    ->where('tokenable_type', get_class($user))
                    ->max('last_used_at');
            }
        } catch (\Throwable $e) {
            $lastLogin = null;
        }

        $names = [1 => 'Dispatched', 2 => 'Accepted', 3 => 'On-Process', 4 => 'Done', 5 => 'Delivered', 9 => 'Rejected', 10 => 'Canceled'];
        $byStatus = [];
        foreach ($names as $n) {
            $byStatus[$n] = 0;
        }
        $total = 0;
        $monthly = [];
        $patientsOut = [];
        $requestsOut = [];
        $patientsCount = 0;
        $thisMonth = 0;
        $first = null;
        $last = null;

        if ($uid) {
            $reqBase = function () use ($uid) {
                return DB::table('scan_requests')->where('refered_by', $uid)->whereNull('deleted_at');
            };
            foreach ($reqBase()->selectRaw('status, COUNT(*) as c')->groupBy('status')->get() as $row) {
                $n = $names[(int) $row->status] ?? null;
                if ($n) {
                    $byStatus[$n] += (int) $row->c;
                }
                $total += (int) $row->c;
            }
            $agg = $reqBase()->selectRaw('MIN(created_at) as first_at, MAX(created_at) as last_at')->first();
            $first = $agg->first_at ?? null;
            $last = $agg->last_at ?? null;
            $thisMonth = $reqBase()->where('created_at', '>=', Carbon::now()->startOfMonth())->count();

            $start = Carbon::now()->startOfMonth()->subMonths(11);
            $counts = $reqBase()->where('created_at', '>=', $start)
                ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as ym, COUNT(*) as c")
                ->groupBy('ym')->pluck('c', 'ym');
            for ($i = 0; $i < 12; $i++) {
                $d = $start->copy()->addMonths($i);
                $monthly[] = ['month' => $d->format('Y-m'), 'label' => $d->format('M Y'), 'count' => (int) ($counts[$d->format('Y-m')] ?? 0)];
            }

            $patientsCount = DB::table('patients')->where('refered_by', $uid)->whereNull('deleted_at')->count();
            $reqCounts = $reqBase()->selectRaw('patient_id, COUNT(*) as c')->groupBy('patient_id')->pluck('c', 'patient_id');
            $patientsOut = DB::table('patients')->where('refered_by', $uid)->whereNull('deleted_at')
                ->orderByDesc('created_at')->limit(50)
                ->get(['id', 'name_en', 'name_ar', 'telephone', 'email', 'gender', 'created_at'])
                ->map(function ($p) use ($reqCounts) {
                    $p->requests_count = (int) ($reqCounts[$p->id] ?? 0);
                    return $p;
                })->values();

            $rows = DB::table('scan_requests as r')
                ->leftJoin('patients as p', 'p.id', '=', 'r.patient_id')
                ->where('r.refered_by', $uid)->whereNull('r.deleted_at')
                ->orderByDesc('r.created_at')->limit(25)
                ->get(['r.id', 'r.rq_num', 'r.patient_id', 'p.name_en as patient_name', 'r.status', 'r.created_at']);
            $requestsOut = $rows->map(function ($r) use ($names) {
                return [
                    'id' => $r->id,
                    'rq_num' => $r->rq_num,
                    'patient_id' => $r->patient_id,
                    'patient_name' => $r->patient_name,
                    'status' => $names[(int) $r->status] ?? null,
                    'status_id' => (int) $r->status,
                    'created_at' => $r->created_at,
                ];
            })->values();
        }

        return response()->json([
            'doctor' => [
                'id' => $doctor->id,
                'user_id' => $doctor->user_id,
                'name' => $doctor->name,
                'name_ar' => $doctor->name_ar,
                'active' => (int) $doctor->active,
                'points' => $doctor->points,
                'interstedToRecvMails' => $doctor->interstedToRecvMails,
                'interstedToRecvNot' => $doctor->interstedToRecvNot,
                'photo' => $doctor->photo,
                'created_at' => $doctor->created_at,
            ],
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'whatsapp' => $user->whatsapp,
                'active' => (int) $user->active,
                'email_verified_at' => $user->email_verified_at,
                'created_at' => $user->created_at,
                'last_login_at' => $lastLogin,
            ] : null,
            'stats' => [
                'patients_count' => $patientsCount,
                'requests_total' => $total,
                'requests_by_status' => $byStatus,
                'requests_this_month' => $thisMonth,
                'last_request_at' => $last,
                'first_request_at' => $first,
            ],
            'series' => ['monthly' => $monthly],
            'patients' => $patientsOut,
            'requests' => $requestsOut,
        ], 200);
    }
}
