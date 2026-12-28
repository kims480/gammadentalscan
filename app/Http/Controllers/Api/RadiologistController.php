<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\QueueToken;
use App\Models\ScanRequests;
use App\Models\ScanStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The Radiologist screen. A patient belongs to a ROOM, not to a person: whoever sits in that room sees the
 * room's queue, calls the next patient (or a specific token, for a rescan), starts the scan and marks it completed.
 * The waiting-room display and the reception page read the same tokens, so all screens stay in step.
 */
class RadiologistController extends Controller
{
    const ACTIVE = ['called', 'serving'];

    public function __construct()
    {
        $this->middleware('role:SUPER_ADMIN|DEVELOPER|ADMIN|RADIOLOGIST');
    }

    private function today(): string
    {
        return now(config('app.clinic_timezone'))->toDateString();
    }

    private function dayTokens()
    {
        return QueueToken::withoutGlobalScopes()->where('branch_id', \App\Branches\BranchContext::effective())->whereDate('day', $this->today())->orderByDesc('priority')->orderBy('scheduled_at')->orderBy('number')->get();
    }

    private function manager(Request $request): bool
    {
        return $request->user()->hasAnyRole(['SUPER_ADMIN', 'DEVELOPER', 'ADMIN']);
    }

    private function roomsList(): array
    {
        $branch = \App\Models\Branch::find(\App\Branches\BranchContext::effective());
        return $branch ? $branch->room_list : [];
    }

    public function rooms()
    {
        return response()->json(['success' => true, 'rooms' => $this->roomsList(), 'branch' => \App\Models\Branch::find(\App\Branches\BranchContext::effective()), 'display_url' => \Illuminate\Support\Facades\URL::signedRoute('queue.display', ['branch' => \App\Branches\BranchContext::effective()])]);
    }

    public function setRooms(Request $request)
    {
        abort_unless($this->manager($request), 403);
        $data = $request->validate(['rooms' => 'required|array|min:1|max:30', 'rooms.*' => 'required|string|max:40']);
        $rooms = array_values(array_unique(array_map('trim', $data['rooms'])));
        \App\Models\Branch::whereKey(\App\Branches\BranchContext::effective())->update(['rooms' => json_encode($rooms)]);
        return response()->json(['success' => true, 'rooms' => $rooms]);
    }

    private function roomOf(Request $request): string
    {
        return $request->validate(['room' => 'required|string|max:40'])['room'];
    }

    private function inRoom($token, string $room): bool
    {
        return !$token->room || $token->room === $room;
    }

    private function active(string $room)
    {
        return QueueToken::withoutGlobalScopes()->where('branch_id', \App\Branches\BranchContext::effective())->whereDate('day', $this->today())->where('room', $room)->whereIn('status', self::ACTIVE)->orderByDesc('called_at')->first();
    }

    // ---- the board -------------------------------------------------------------------------------------

    public function board(Request $request)
    {
        $room = $this->roomOf($request);
        $tokens = $this->dayTokens();
        $mine = $tokens->filter(function ($t) use ($room) {
            return $this->inRoom($t, $room);
        })->values();
        $current = $this->active($room);
        return response()->json([
            'success' => true,
            'room' => $room,
            'day' => $this->today(),
            'time' => now()->toIso8601String(),
            'current' => $current ? $this->light($current) : null,
            'case' => $current ? $this->caseOf($current) : null,
            'waiting' => $mine->where('status', 'waiting')->values()->map(function ($t) { return $this->light($t); }),
            'finished' => $mine->whereIn('status', ['done', 'no_show'])->sortByDesc('finished_at')->take(15)->values()->map(function ($t) { return $this->light($t); }),
            'counts' => [
                'waiting' => $mine->where('status', 'waiting')->count(),
                'done' => $mine->where('status', 'done')->count(),
                'other_rooms' => $tokens->filter(function ($t) use ($room) { return $t->room && $t->room !== $room && in_array($t->status, ['waiting', 'called', 'serving'], true); })->count(),
            ],
            'rooms' => $this->roomsList(),
        ]);
    }

    public function show(Request $request, $id)
    {
        $token = QueueToken::findOrFail($id);
        return response()->json(['success' => true, 'token' => $this->light($token), 'case' => $this->caseOf($token)]);
    }

    private function light(QueueToken $t): array
    {
        return [
            'id' => $t->id, 'branch_id' => (int) $t->branch_id, 'code' => $t->code, 'status' => $t->status, 'room' => $t->room, 'name' => $t->name, 'priority' => (bool) $t->priority,
            'service' => $t->service, 'request_id' => $t->request_id, 'attempts' => (int) $t->attempts, 'notes' => $t->notes,
            'scheduled_at' => $t->scheduled_at ? $t->scheduled_at->format('H:i') : null,
            'called_at' => $t->called_at ? $t->called_at->toIso8601String() : null,
            'serving_at' => $t->serving_at ? $t->serving_at->toIso8601String() : null,
            'finished_at' => $t->finished_at ? $t->finished_at->toIso8601String() : null,
        ];
    }

    /** Everything the radiologist needs to carry out the scan. Never prices or payments. */
    private function caseOf(QueueToken $t): array
    {
        $out = ['token' => $this->light($t), 'request' => null, 'patient' => null, 'doctor' => null, 'notes' => []];
        $req = $t->request_id ? ScanRequests::with(['patient', 'user'])->find($t->request_id) : null;
        $p = $req && $req->patient ? $req->patient : ($t->patient_id ? \App\Models\Patient::find($t->patient_id) : null);
        if ($p) {
            $out['patient'] = [
                'id' => $p->id, 'code' => $p->code, 'display_name' => $p->display_name, 'name_en' => $p->name_en, 'name_ar' => $p->name_ar, 'gender' => $p->gender, 'age' => $p->age,
                'telephone' => $p->telephone, 'others' => $p->others,
            ];
        } else {
            $out['patient'] = ['id' => null, 'code' => null, 'display_name' => $t->name, 'name_en' => $t->name, 'name_ar' => null, 'gender' => null, 'age' => null, 'telephone' => $t->phone, 'others' => null];
        }
        if ($req) {
            $status = $req->status;
            $out['request'] = [
                'id' => $req->id, 'rqNum' => $req->rq_num,
                'status' => $status ? ['id' => (int) $status->id, 'text' => $status->text] : null,
                'purposesFinal' => $req->purpose, 'getOtherPurpose' => $req->scan_name,
                'twoDImaging' => $req->two_d_imaging, 'threeDImaging' => $req->three_d_imaging,
                'Photography' => $req->photography, 'ThreeDPrinting' => $req->three_d_printing, 'requiredPhoto' => $req->report_type,
                'details' => $req->details,
                'created_at' => $req->created_at ? $req->created_at->toIso8601String() : null,
            ];
            $out['doctor'] = $req->user ? ['id' => $req->user->id, 'code' => optional($req->user->doctorProfile)->code, 'name' => $req->user->name] : null;
            if (\Illuminate\Support\Facades\Schema::hasTable('request_notes')) {
                $out['notes'] = DB::table('request_notes')->leftJoin('users', 'users.id', '=', 'request_notes.user_id')
                    ->where('scan_request_id', $req->id)->orderByDesc('request_notes.id')->limit(20)
                    ->get(['request_notes.id', 'request_notes.body', 'request_notes.is_internal', 'request_notes.created_at', 'users.name as by'])->all();
            }
        }
        return $out;
    }

    // ---- actions ---------------------------------------------------------------------------------------

    private function conflict(QueueToken $active)
    {
        return response()->json([
            'success' => false, 'code' => 'room_busy', 'current' => $this->light($active),
            'message' => 'Finish, skip or release ' . $active->code . ' before calling the next patient.',
        ], 409);
    }

    /** "Next": the first waiting token of this room (or not yet given a room), priority first then appointment time. */
    public function next(Request $request)
    {
        $room = $this->roomOf($request);
        return DB::transaction(function () use ($room, $request) {
            QueueToken::whereDate('day', $this->today())->lockForUpdate()->count();
            if ($busy = $this->active($room)) {
                return $this->conflict($busy);
            }
            $token = $this->dayTokens()->filter(function ($t) use ($room) {
                return $t->status === 'waiting' && $this->inRoom($t, $room);
            })->first();
            if (!$token) {
                return response()->json(['success' => false, 'message' => 'Nobody is waiting for ' . $room . '.'], 404);
            }
            $this->call($token, $room);
            return response()->json(['success' => true, 'message' => 'Now calling ' . $token->code . '.', 'token' => $this->light($token->fresh())]);
        });
    }

    /** Call one specific token (a rescan, or a patient who was skipped). Park=true puts the current patient back in the queue first. */
    public function callToken(Request $request, $id)
    {
        $room = $this->roomOf($request);
        $park = $request->boolean('park');
        return DB::transaction(function () use ($room, $id, $park) {
            $token = QueueToken::whereDate('day', $this->today())->lockForUpdate()->findOrFail($id);
            $busy = $this->active($room);
            if ($busy && $busy->id !== $token->id) {
                if (!$park) {
                    return $this->conflict($busy);
                }
                $busy->update(['status' => 'waiting']);
            }
            $this->call($token, $room);
            return response()->json(['success' => true, 'message' => 'Now calling ' . $token->code . '.', 'token' => $this->light($token->fresh())]);
        });
    }

    private function call(QueueToken $token, string $room): void
    {
        $token->update(['status' => 'called', 'called_at' => now(), 'finished_at' => null, 'room' => $room, 'radiologist_id' => Auth::user()->id]);
    }

    public function start(Request $request, $id)
    {
        $token = QueueToken::findOrFail($id);
        abort_unless(in_array($token->status, ['called', 'serving'], true), 409, 'Call the patient first.');
        $first = $token->status === 'called';
        $token->update(['status' => 'serving', 'serving_at' => $first ? now() : $token->serving_at, 'attempts' => $first ? (int) $token->attempts + 1 : $token->attempts, 'radiologist_id' => Auth::user()->id]);
        $this->requestProcessing($token, $request->user());
        return response()->json(['success' => true, 'token' => $this->light($token->fresh())]);
    }

    public function complete(Request $request, $id)
    {
        $data = $request->validate(['notes' => 'nullable|string|max:300']);
        $token = QueueToken::findOrFail($id);
        abort_unless(in_array($token->status, self::ACTIVE, true), 409, 'This patient is not being scanned.');
        if ($token->status === 'called') {
            $token->attempts = max(1, (int) $token->attempts + 1);
        }
        $token->update(['status' => 'done', 'finished_at' => now(), 'scan_notes' => $data['notes'] ?? $token->scan_notes, 'attempts' => max(1, (int) $token->attempts), 'radiologist_id' => Auth::user()->id]);
        $this->requestProcessing($token, $request->user());
        return response()->json(['success' => true, 'message' => $token->code . ' completed.', 'token' => $this->light($token->fresh())]);
    }

    /** The patient did not come: marked as no show (can still be called again later). */
    public function skip(Request $request, $id)
    {
        $token = QueueToken::findOrFail($id);
        $token->update(['status' => 'no_show', 'finished_at' => now()]);
        return response()->json(['success' => true, 'message' => $token->code . ' skipped.', 'token' => $this->light($token->fresh())]);
    }

    /** Back to the waiting list (e.g. the patient needs a moment). */
    public function release(Request $request, $id)
    {
        $token = QueueToken::findOrFail($id);
        $token->update(['status' => 'waiting', 'called_at' => null, 'finished_at' => null]);
        return response()->json(['success' => true, 'token' => $this->light($token->fresh())]);
    }

    /** Scanning has started: the linked request moves to On-Process (only forward from Dispatched/Accepted). */
    private function requestProcessing(QueueToken $token, $user): void
    {
        if (!$token->request_id) {
            return;
        }
        $sr = ScanRequests::find($token->request_id);
        if (!$sr || !$sr->status || !in_array((int) $sr->status->id, [1, 2], true)) {
            return;
        }
        $sr->status = 3;
        $sr->save();
        ScanStatus::updateOrCreate(
            ['scan_request_id' => $sr->id, 'Action_id' => 3],
            ['Action_by' => $user->id, 'updated_at' => now()]
        );
        \App\Services\ScanRequestNotifier::statusChanged($sr, $user);
    }
}
