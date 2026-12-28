<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RequestNote;
use App\Models\ScanRequests;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Per-request extras: notes tied to the Process (status), payment method, doctor feedback.
 *
 * {id} is the request id or its RQ number (the request pages use either).
 * Staff (SUPER_ADMIN / DEVELOPER / ADMIN) can reach every request; a doctor only their own.
 */
class RequestExtrasController extends Controller
{
    const MANAGER_ROLES = ['SUPER_ADMIN', 'DEVELOPER', 'ADMIN'];
    // statuses in which the doctor can leave feedback
    const FEEDBACK_STATUSES = [4, 5]; // Done, Delivered
    const STATUS_TEXT = [
        1 => 'Dispatched', 2 => 'Accepted', 3 => 'On-Process', 4 => 'Done',
        5 => 'Delivered', 9 => 'Rejected', 10 => 'Canceled',
    ];

    private function isManager(Request $request)
    {
        return $request->user()->hasAnyRole(self::MANAGER_ROLES);
    }

    /** The request, if this user may see it; null otherwise (same answer for "missing" and "not yours"). */
    private function find(Request $request, $id)
    {
        $q = ScanRequests::with(['patient' => function ($q) {
            $q->select('id', 'code', 'name_en', 'name_ar', 'dob', 'age');
        }])->where(function ($q) use ($id) {
            $q->where('rq_num', $id);
            if (ctype_digit((string) $id)) {
                $q->orWhere('id', (int) $id);
            }
        });
        if (!$this->isManager($request)) {
            if (!$request->user()->hasRole('DOCTOR')) {
                return null;
            }
            $q->where('refered_by', $request->user()->id);
        }
        return $q->first();
    }

    private function notFound()
    {
        return response()->json(['success' => false, 'message' => 'Request not found'], 404);
    }

    private function statusId(ScanRequests $r)
    {
        // the status accessor turns the number into an object; the raw attribute is the number
        $raw = $r->getAttributes()['status'] ?? null;
        return $raw === null ? null : (int) $raw;
    }

    private function noteRow(RequestNote $n, Request $request)
    {
        return [
            'id' => $n->id,
            'body' => $n->body,
            'status_id' => $n->status_id,
            'status_text' => self::STATUS_TEXT[$n->status_id] ?? null,
            'is_internal' => (bool) $n->is_internal,
            'author' => $n->author ? ['id' => $n->author->id, 'name' => $n->author->name] : null,
            'mine' => (int) $n->user_id === (int) $request->user()->id,
            'created_at' => $n->created_at ? $n->created_at->toDateTimeString() : null,
        ];
    }

    private function payload(ScanRequests $r, Request $request)
    {
        $manager = $this->isManager($request);
        $notes = $r->notes()->with('author:id,name')
            ->when(!$manager, function ($q) {
                $q->where('is_internal', false);
            })
            ->orderBy('created_at')->orderBy('id')->get();

        $status = $this->statusId($r);
        $rating = $r->getAttributes()['feedback_rating'] ?? null;
        $pm = $r->payment_method;

        return [
            'success' => true,
            'request_id' => $r->id,
            'rq_num' => $r->rq_num,
            'status' => ['id' => $status, 'text' => self::STATUS_TEXT[$status] ?? null],
            'payment_method' => $pm,
            'payment_label' => $pm ? (ScanRequests::PAYMENT_METHODS[$pm] ?? $pm) : null,
            'payment_methods' => ScanRequests::PAYMENT_METHODS,
            'patient_name' => $r->patient ? $r->patient->display_name : null,
            'patient_code' => $r->patient ? $r->patient->code : null,
            'patient_age' => $r->patient ? $r->patient->age : null,
            'notes' => $notes->map(function ($n) use ($request) {
                return $this->noteRow($n, $request);
            })->values(),
            'feedback' => $rating ? [
                'rating' => (int) $rating,
                'comment' => $r->getAttributes()['feedback_comment'] ?? null,
                'at' => $r->getAttributes()['feedback_at'] ?? null,
            ] : null,
            'can' => [
                'note' => true,
                'internal_note' => $manager,
                'edit_payment' => $manager,
                'feedback' => in_array($status, self::FEEDBACK_STATUSES, true),
            ],
        ];
    }

    /** GET /scanrequest/{id}/extras */
    public function show(Request $request, $id)
    {
        $r = $this->find($request, $id);
        return $r ? response()->json($this->payload($r, $request)) : $this->notFound();
    }

    /** POST /scanrequest/{id}/notes   body, is_internal (staff only) */
    public function addNote(Request $request, $id)
    {
        $r = $this->find($request, $id);
        if (!$r) {
            return $this->notFound();
        }
        $data = $request->validate([
            'body' => 'required|string|max:5000',
            'is_internal' => 'nullable|boolean',
        ]);
        $note = RequestNote::create([
            'scan_request_id' => $r->id,
            'user_id' => $request->user()->id,
            // the Process step the request is in right now
            'status_id' => $this->statusId($r),
            'body' => trim($data['body']),
            'is_internal' => $this->isManager($request) && $request->boolean('is_internal'),
        ]);
        return response()->json(['success' => true, 'note' => $this->noteRow($note->load('author:id,name'), $request)], 201);
    }

    /** DELETE /scanrequest/{id}/notes/{noteId}  (author, or staff) */
    public function deleteNote(Request $request, $id, $noteId)
    {
        $r = $this->find($request, $id);
        if (!$r) {
            return $this->notFound();
        }
        $note = RequestNote::where('scan_request_id', $r->id)->find($noteId);
        if (!$note || (!$this->isManager($request) && (int) $note->user_id !== (int) $request->user()->id)) {
            return response()->json(['success' => false, 'message' => 'Note not found'], 404);
        }
        $note->delete();
        return response()->json(['success' => true]);
    }

    /** PUT /scanrequest/{id}/payment   payment_method (staff only) */
    public function setPayment(Request $request, $id)
    {
        if (!$this->isManager($request)) {
            return response()->json(['success' => false, 'message' => 'You are not authorized to access'], 403);
        }
        $r = $this->find($request, $id);
        if (!$r) {
            return $this->notFound();
        }
        $data = $request->validate([
            'payment_method' => ['nullable', Rule::in(array_keys(ScanRequests::PAYMENT_METHODS))],
        ]);
        $r->payment_method = $data['payment_method'] ?? null;
        $r->save();
        return response()->json($this->payload($r->fresh(['patient']), $request));
    }

    /** PUT /scanrequest/{id}/feedback   rating 1-5, comment (the doctor who sent the request, or staff) */
    public function setFeedback(Request $request, $id)
    {
        $r = $this->find($request, $id);
        if (!$r) {
            return $this->notFound();
        }
        if (!in_array($this->statusId($r), self::FEEDBACK_STATUSES, true)) {
            return response()->json(['success' => false, 'message' => 'Feedback can be given once the request is Done or Delivered.'], 422);
        }
        $data = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:2000',
        ]);
        $r->forceFill([
            'feedback_rating' => $data['rating'],
            'feedback_comment' => isset($data['comment']) && trim($data['comment']) !== '' ? trim($data['comment']) : null,
            'feedback_at' => now(),
        ])->save();
        return response()->json($this->payload($r->fresh(['patient']), $request));
    }
}
