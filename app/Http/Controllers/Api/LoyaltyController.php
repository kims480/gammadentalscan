<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Offer;
use App\Models\Patient;
use App\Models\Points;
use App\Models\Rating;
use App\Models\Reward;
use App\Models\ScanRequests;
use App\Models\User;
use App\Services\Loyalty;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Points, rewards and ratings. Management is for staff; doctors see their own and rate their requests. */
class LoyaltyController extends Controller
{
    private function staffOnly(): void
    {
        abort_unless(Auth::user()->hasAnyRole(['SUPER_ADMIN', 'DEVELOPER', 'ADMIN']), 403, 'Not allowed.');
    }

    private function who(string $type, $id): array
    {
        return $type === 'patient' ? ['patient_id' => (string) $id] : ['user_id' => (int) $id];
    }

    private function board(string $column, $names, $codes)
    {
        return Points::whereNotNull($column)->get([$column, 'amount'])->groupBy($column)->map(function ($rows, $id) use ($names, $codes) {
            $earned = (int) $rows->where('amount', '>', 0)->sum('amount');
            return ['id' => $id, 'code' => $codes[$id] ?? null, 'name' => $names[$id] ?? ('#' . $id), 'balance' => (int) $rows->sum('amount'), 'earned' => $earned, 'tier' => Loyalty::tier($earned)];
        })->sortByDesc('earned')->values()->take(100);
    }

    public function overview()
    {
        $this->staffOnly();
        $doctors = User::role('DOCTOR')->pluck('name', 'users.id');
        $patients = Patient::get(['id', 'name_ar', 'name_en'])->mapWithKeys(fn ($p) => [$p->id => $p->display_name]);
        $codes = ['patient_id' => Patient::pluck('id', 'id'), 'user_id' => \App\Models\Doctors::withoutGlobalScope('active')->pluck('id', 'user_id')];
        $ratings = Rating::orderByDesc('id')->limit(100)->get()->map(function ($r) use ($doctors, $patients) {
            $scan = ScanRequests::with('patient')->find($r->request_id);
            return [
                'id' => $r->id, 'stars' => $r->stars, 'comment' => $r->comment, 'published' => $r->published, 'source' => $r->source,
                'name' => $r->source === 'doctor' ? ($doctors[$r->user_id] ?? 'Doctor') : ($patients[$r->patient_id] ?? 'Patient'),
                'rq_num' => optional($scan)->rq_num,
                'patient' => $scan && $scan->patient ? $scan->patient->display_name : null,
                'created_at' => optional($r->created_at)->toDateString(),
            ];
        });
        return response()->json([
            'success' => true,
            'rules' => Loyalty::rules(),
            'doctors' => $this->board('user_id', $doctors, $codes['user_id']),
            'patients' => $this->board('patient_id', $patients, $codes['patient_id']),
            'rewards' => Reward::orderBy('audience')->orderBy('cost')->get(),
            'ratings' => $ratings,
            'average' => round((float) Rating::avg('stars'), 1),
            'count' => Rating::count(),
            'people' => [
                'doctor' => $doctors->map(fn ($n, $id) => ['id' => $id, 'code' => $codes['user_id'][$id] ?? null, 'name' => $n])->values(),
                'patient' => $patients->map(fn ($n, $id) => ['id' => $id, 'code' => $codes['patient_id'][$id] ?? null, 'name' => $n])->values(),
            ],
        ]);
    }

    public function saveRules(Request $request)
    {
        $this->staffOnly();
        $rules = [];
        foreach (array_keys(Loyalty::DEFAULTS) as $k) $rules[$k] = 'required|integer|min:0|max:10000';
        Loyalty::saveRules($request->validate($rules));
        return response()->json(['success' => true, 'message' => 'Rules saved. They apply from now on.']);
    }

    /** Give or take points by hand. */
    public function adjust(Request $request)
    {
        $this->staffOnly();
        $data = $request->validate([
            'type' => 'required|in:doctor,patient',
            'id' => ['required', $request->input('type') === 'patient' ? 'string' : 'integer', 'exists:' . ($request->input('type') === 'patient' ? 'patients' : 'users') . ',id'],
            'amount' => 'required|integer|min:-100000|max:100000|not_in:0', 'reason' => 'required|string|max:190',
        ]);
        $who = $this->who($data['type'], $data['id']);
        abort_if($data['amount'] < 0 && Loyalty::summary($who)['balance'] + $data['amount'] < 0, 422, 'Not enough points.');
        Points::create($who + ['amount' => $data['amount'], 'kind' => 'manual', 'reason' => $data['reason'], 'created_by' => Auth::user()->id]);
        return response()->json(['success' => true, 'message' => 'Points updated.']);
    }

    public function saveReward(Request $request, $id = null)
    {
        $this->staffOnly();
        $data = $request->validate(['title' => 'required|string|max:150', 'cost' => 'required|integer|min:1|max:100000', 'audience' => 'required|in:doctor,patient', 'active' => 'boolean']);
        $reward = $id ? Reward::findOrFail($id) : new Reward();
        $reward->fill($data)->save();
        return response()->json(['success' => true, 'message' => 'Reward saved.'], $id ? 200 : 201);
    }

    public function deleteReward($id)
    {
        $this->staffOnly();
        Reward::findOrFail($id)->delete();
        return response()->json(['success' => true, 'message' => 'Reward deleted.']);
    }

    public function redeem(Request $request, $id)
    {
        $this->staffOnly();
        $reward = Reward::findOrFail($id);
        $data = $request->validate(['id' => 'required|integer']);
        $who = $this->who($reward->audience, $data['id']);
        abort_if(Loyalty::summary($who)['balance'] < $reward->cost, 422, 'Not enough points for this reward.');
        Points::create($who + ['amount' => -$reward->cost, 'kind' => 'redeem', 'reason' => 'Reward: ' . $reward->title, 'created_by' => Auth::user()->id]);
        return response()->json(['success' => true, 'message' => $reward->title . ' redeemed.']);
    }

    public function publishRating(Request $request, $id)
    {
        $this->staffOnly();
        $data = $request->validate(['published' => 'required|boolean']);
        Rating::findOrFail($id)->update($data);
        return response()->json(['success' => true]);
    }

    /** A doctor's own points, rewards and current offers. */
    public function mine()
    {
        $user = Auth::user();
        $offers = Offer::current()->get()->filter(function ($o) use ($user) {
            return $o->audience === 'all' || ($o->audience === 'doctors' && $user->hasRole('DOCTOR'))
                || ($o->audience === 'selected' && in_array($user->id, $o->doctor_ids ?: []));
        })->values();
        return response()->json([
            'success' => true,
            'points' => Loyalty::summary(['user_id' => $user->id]),
            'history' => Points::where('user_id', $user->id)->orderByDesc('id')->limit(50)->get(['amount', 'reason', 'created_at']),
            'rewards' => Reward::where('audience', 'doctor')->where('active', true)->orderBy('cost')->get(['title', 'cost']),
            'offers' => $offers,
        ]);
    }

    /** The rating a doctor gave one of their requests (GET), or gives it (POST). */
    public function rateRequest(Request $request, $requestId)
    {
        $scan = ScanRequests::findOrFail($requestId);
        $mine = (int) $scan->getRawOriginal('refered_by') === (int) Auth::user()->id;
        $current = Rating::where('request_id', $scan->id)->where('source', 'doctor')->first();
        if ($request->isMethod('get')) {
            return response()->json(['success' => true, 'can_rate' => $mine, 'rating' => $current]);
        }
        abort_unless($mine, 403, 'Only the referring doctor can rate this request.');
        $data = $request->validate(['stars' => 'required|integer|min:1|max:5', 'comment' => 'nullable|string|max:500']);
        $rating = Rating::updateOrCreate(['request_id' => $scan->id, 'source' => 'doctor'], $data + ['user_id' => Auth::user()->id]);
        Loyalty::award(['user_id' => Auth::user()->id], $scan->id, 'rating', Loyalty::rules()['doctor_rating'], 'Rated request ' . $scan->rq_num);
        return response()->json(['success' => true, 'message' => 'Thank you for your rating.', 'rating' => $rating]);
    }
}
