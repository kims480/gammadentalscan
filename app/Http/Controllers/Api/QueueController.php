<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Branches\BranchContext;
use App\Models\Branch;
use App\Models\Patient;
use App\Models\QueueToken;
use App\Models\Services;
use App\Services\Messaging;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/** Reception desk: numbered tokens with an assigned date and time, calling, and messages to the patient. */
class QueueController extends Controller
{
    public function __construct()
    {
        $this->middleware('role:SUPER_ADMIN|DEVELOPER|ADMIN')->except('display');
    }

    /** Today where the clinic is (the server clock may be on another time zone). */
    private function today(): string
    {
        return now(config('app.clinic_timezone'))->toDateString();
    }

    private function dayList(string $day)
    {
        return QueueToken::whereDate('day', $day)->orderByDesc('priority')->orderBy('scheduled_at')->orderBy('number')->get();
    }

    public function index(Request $request)
    {
        $day = $request->validate(['day' => 'nullable|date_format:Y-m-d'])['day'] ?? $this->today();
        return response()->json([
            'success' => true,
            'day' => $day,
            'tokens' => $this->dayList($day),
            'patients' => Patient::orderByDesc('id')->limit(1000)->get(['id', 'code', 'name_ar', 'name_en', 'telephone', 'email']),
            'services' => Services::where('available', true)->orderBy('sort')->orderBy('name')->pluck('name'),
            'branch' => Branch::find(BranchContext::effective()),
            'display_url' => URL::signedRoute('queue.display', ['branch' => BranchContext::effective()]),
            'direct' => ['email' => (bool) Messaging::ready('email'), 'whatsapp' => (bool) Messaging::ready('whatsapp'), 'sms' => (bool) Messaging::ready('sms')],
        ]);
    }

    private function rules(): array
    {
        return [
            'scheduled_at' => 'required|date',
            'patient_id' => 'nullable|integer|exists:patients,id',
            'name' => 'required|string|max:150',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:190',
            'request_id' => 'nullable|integer|exists:scan_requests,id',
            'service' => 'nullable|string|max:150',
            'room' => 'nullable|string|max:40',
            'priority' => 'boolean',
            'notes' => 'nullable|string|max:300',
        ];
    }

    private function nextNumber(string $day, ?int $branch = null): int
    {
        return (int) QueueToken::withoutGlobalScopes()->where('branch_id', $branch ?: BranchContext::effective())->whereDate('day', $day)->max('number') + 1;
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());
        $at = \Carbon\Carbon::parse($data['scheduled_at']);
        $token = DB::transaction(function () use ($data, $at) {
            $branch = BranchContext::effective();
            QueueToken::withoutGlobalScopes()->where('branch_id', $branch)->whereDate('day', $at->toDateString())->lockForUpdate()->count(); // one number per person
            return QueueToken::create($data + ['branch_id' => $branch, 'day' => $at->toDateString(), 'number' => $this->nextNumber($at->toDateString(), $branch), 'created_by' => Auth::user()->id]);
        });
        return response()->json(['success' => true, 'message' => 'Token ' . $token->code . ' created.', 'token' => $token], 201);
    }

    public function update(Request $request, $id)
    {
        $token = QueueToken::findOrFail($id);
        $data = $request->validate($this->rules());
        $at = \Carbon\Carbon::parse($data['scheduled_at']);
        if ($at->toDateString() !== $token->day->toDateString()) {
            // moved to another day: it gets that day's next number
            $data['day'] = $at->toDateString();
            $data['number'] = $this->nextNumber($data['day'], (int) $token->branch_id);
            $data['status'] = 'waiting';
        }
        $token->update($data);
        return response()->json(['success' => true, 'message' => 'Token updated.', 'token' => $token->fresh()]);
    }

    public function status(Request $request, $id)
    {
        $data = $request->validate(['status' => 'required|in:' . implode(',', QueueToken::STATUSES), 'room' => 'nullable|string|max:40']);
        $token = QueueToken::findOrFail($id);
        $token->status = $data['status'];
        if (!empty($data['room'])) $token->room = $data['room'];
        if ($data['status'] === 'called') $token->called_at = now();
        if (in_array($data['status'], ['done', 'no_show', 'cancelled'], true)) $token->finished_at = now();
        $token->save();
        return response()->json(['success' => true, 'token' => $token]);
    }

    /** Calls the next waiting token of today (priority first, then by appointment time). */
    public function next(Request $request)
    {
        $room = $request->validate(['room' => 'nullable|string|max:40'])['room'] ?? null;
        $branch = BranchContext::effective();
        $token = $this->dayList($this->today())->where('branch_id', $branch)->firstWhere('status', 'waiting');
        if (!$token) return response()->json(['success' => false, 'message' => 'Nobody is waiting.'], 404);
        $token->update(['status' => 'called', 'called_at' => now(), 'room' => $room ?: $token->room]);
        return response()->json(['success' => true, 'message' => 'Now calling ' . $token->code . '.', 'token' => $token]);
    }

    /** Appointment or "your turn" message to the patient. */
    public function notify(Request $request, $id)
    {
        $data = $request->validate([
            'channels' => 'required|array|min:1',
            'channels.*' => 'in:email,whatsapp,sms',
            'kind' => 'required|in:appointment,turn',
        ]);
        $token = QueueToken::findOrFail($id);
        $text = $data['kind'] === 'turn'
            ? 'Gamma Dental Scan: it is your turn, token ' . $token->code . ($token->room ? ', please go to ' . $token->room : '') . '.'
            : 'Gamma Dental Scan: your appointment is on ' . $token->scheduled_at->format('D d M Y \a\t H:i') . '. Your token is ' . $token->code . ($token->service ? ' (' . $token->service . ')' : '') . '.';
        $subject = 'Gamma Dental Scan - token ' . $token->code;
        $digits = preg_replace('/^00/', '', preg_replace('/\D+/', '', (string) $token->phone));
        $out = ['success' => true, 'sent' => [], 'links' => [], 'errors' => []];
        foreach (array_unique($data['channels']) as $channel) {
            if ($channel === 'email' && !$token->email) { $out['errors'][$channel] = 'No email address on this token.'; continue; }
            if ($channel !== 'email' && strlen($digits) < 7) { $out['errors'][$channel] = 'No phone number on this token.'; continue; }
            if (Messaging::ready($channel)) {
                try {
                    if ($channel === 'email') Messaging::email($token->email, $subject, $text);
                    elseif ($channel === 'whatsapp') Messaging::whatsapp($digits, $text, url('/'));
                    else Messaging::sms($digits, $text);
                    $out['sent'][] = $channel;
                    continue;
                } catch (\Throwable $e) {
                    $out['errors'][$channel] = $e->getMessage();
                }
            }
            $out['links'][$channel] = $channel === 'email' ? 'mailto:' . $token->email . '?subject=' . rawurlencode($subject) . '&body=' . rawurlencode($text)
                : ($channel === 'whatsapp' ? 'https://wa.me/' . $digits . '?text=' . rawurlencode($text) : 'sms:+' . $digits . '?body=' . rawurlencode($text));
        }
        $token->update(['notified_at' => now()]);
        return response()->json($out);
    }

    public function destroy($id)
    {
        QueueToken::findOrFail($id)->delete();
        return response()->json(['success' => true]);
    }

    /** Waiting-room screen: numbers only, no names. Opened with a signed link. */
    public function display(Request $request)
    {
        // Public screen (signed link): no signed-in user, so the branch comes from the link.
        $branch = (int) $request->query('branch') ?: BranchContext::mainId();
        $tokens = $this->dayList($this->today())->where('branch_id', $branch);
        $view = [
            'branch' => Branch::find($branch),
            'current' => $tokens->whereIn('status', ['called', 'serving'])->sortByDesc('called_at')->take(4)->values(),
            'waiting' => $tokens->where('status', 'waiting')->take(10)->values(),
        ];
        return response()->view('queue.display', $view)->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'no-store');
    }
}
