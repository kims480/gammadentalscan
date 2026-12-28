<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\ScanRequests;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The quick view under the users list: who this is and what they have done. */
class UserInsightsController extends Controller
{
    public function __construct()
    {
        $this->middleware('role:SUPER_ADMIN|DEVELOPER|ADMIN');
    }

    public function show($id)
    {
        $user = User::withoutGlobalScopes()->findOrFail($id);
        $referred = fn () => ScanRequests::where('refered_by', $user->id);
        $monthStart = now(config('app.clinic_timezone'))->startOfMonth()->utc();
        $lastSeen = DB::table('personal_access_tokens')
            ->where('tokenable_id', $user->id)->where('tokenable_type', get_class($user))
            ->max('last_used_at');

        return response()->json([
            'success' => true,
            'user' => [
                'id' => $user->id, 'doctor_code' => optional($user->doctorProfile)->code, 'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone,
                'whatsapp' => $user->whatsapp, 'active' => (bool) $user->active,
                'created_at' => optional($user->created_at)->toDateString(),
                'last_seen' => $lastSeen ? substr($lastSeen, 0, 10) : null,
            ],
            'roles' => $user->roles->where('guard_name', 'web')->pluck('name')->values(),
            'permissions' => $user->getAllPermissions()->pluck('name')->unique()->values(),
            'stats' => [
                'requests' => $referred()->count(),
                'requests_month' => $referred()->where('created_at', '>=', $monthStart)->count(),
                'patients' => Patient::where('refered_by', $user->id)->count(),
                'payments' => Payment::where('created_by', $user->id)->count(),
            ],
            'requests' => $referred()->with('patient')->orderByDesc('id')->limit(6)->get()->map(fn ($r) => [
                'id' => $r->id, 'rq_num' => trim($r->rq_num), 'status' => $r->status,
                'patient' => optional($r->patient)->display_name, 'date' => optional($r->created_at)->toDateString(),
            ]),
        ]);
    }
}
