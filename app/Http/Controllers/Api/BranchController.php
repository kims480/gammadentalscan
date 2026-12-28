<?php

namespace App\Http\Controllers\Api;

use App\Branches\BranchContext;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\QueueToken;
use App\Models\ScanRequests;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Branches: the list, their setup, which branch each staff member works in, and patient transfers between branches. */
class BranchController extends Controller
{
    private const OWNERS = ['SUPER_ADMIN', 'DEVELOPER'];
    private const STAFF = ['ADMIN', 'CASHIER', 'RADIOLOGIST'];

    private function owner(Request $request): bool
    {
        return $request->user()->hasAnyRole(self::OWNERS);
    }

    public function index(Request $request)
    {
        $user = $request->user();
        return response()->json([
            'success' => true,
            'branches' => Branch::orderByDesc('is_main')->orderBy('name')->get(),
            'mine' => $user->branch_id ? (int) $user->branch_id : BranchContext::mainId(),
            'main' => BranchContext::mainId(),
            'can_switch' => BranchContext::seesAll($user),
            'restricted' => !BranchContext::seesAll($user) && $user->hasAnyRole(self::STAFF),
            'can_manage' => $this->owner($request),
        ]);
    }

    private function rules(?int $id = null): array
    {
        return [
            'name' => 'required|string|max:80',
            'name_ar' => 'nullable|string|max:80',
            'code' => ['required', 'string', 'max:12', Rule::unique('branches', 'code')->ignore($id)],
            'address' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:40',
            'active' => 'boolean',
            'rooms' => 'nullable|array|max:30',
            'rooms.*' => 'string|max:40',
        ];
    }

    private function fields(array $d): array
    {
        if (array_key_exists('rooms', $d)) $d['rooms'] = json_encode(array_values(array_unique(array_map('trim', $d['rooms'] ?? []))));
        if (isset($d['code'])) $d['code'] = strtoupper($d['code']);
        return $d;
    }

    public function store(Request $request)
    {
        abort_unless($this->owner($request), 403);
        $branch = Branch::create($this->fields($request->validate($this->rules())) + ['is_main' => false, 'number_block' => \App\Support\PublicCode::nextBlock()]);
        return response()->json(['success' => true, 'message' => 'Branch added.', 'branch' => $branch], 201);
    }

    public function update(Request $request, $id)
    {
        abort_unless($this->owner($request), 403);
        $branch = Branch::findOrFail($id);
        $data = $request->validate($this->rules((int) $id));
        if ($branch->is_main) $data['active'] = true; // the main branch cannot be switched off
        $branch->update($this->fields($data));
        return response()->json(['success' => true, 'message' => 'Branch saved.', 'branch' => $branch->fresh()]);
    }

    public function staff(Request $request)
    {
        abort_unless($this->owner($request), 403);
        $users = User::role(self::STAFF)->where('active', 1)->orderBy('name')->get(['id', 'name', 'email', 'branch_id']);
        $users->each(function ($u) { $u->setAttribute('roles_list', $u->getRoleNames()); });
        return response()->json(['success' => true, 'staff' => $users]);
    }

    public function setStaffBranch(Request $request, $id)
    {
        abort_unless($this->owner($request), 403);
        $data = $request->validate(['branch_id' => 'required|integer|exists:branches,id']);
        $user = User::findOrFail($id);
        DB::table('users')->where('id', $user->id)->update(['branch_id' => $data['branch_id']]);
        return response()->json(['success' => true, 'message' => $user->name . ' now works in ' . Branch::find($data['branch_id'])->name . '.']);
    }

    /**
     * Sends a patient to another branch. The request goes with its waiting/called/serving tokens, which join the end of
     * that branch's queue today. Payments already taken stay with the branch that took them.
     */
    public function transfer(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(array_merge(self::OWNERS, ['ADMIN', 'RADIOLOGIST'])), 403);
        $data = $request->validate([
            'scan_request_id' => 'nullable|integer',
            'queue_token_id' => 'nullable|integer',
            'to_branch_id' => 'required|integer|exists:branches,id',
            'note' => 'nullable|string|max:300',
        ]);
        if (empty($data['scan_request_id']) && empty($data['queue_token_id'])) {
            return response()->json(['success' => false, 'message' => 'Choose a request or a queue token to transfer.'], 422);
        }
        $to = Branch::where('active', true)->find($data['to_branch_id']);
        if (!$to) return response()->json(['success' => false, 'message' => 'That branch is not available.'], 422);

        $token = !empty($data['queue_token_id']) ? QueueToken::findOrFail($data['queue_token_id']) : null; // limited to what this user may see
        $scan = !empty($data['scan_request_id']) ? ScanRequests::findOrFail($data['scan_request_id'])
            : ($token && $token->request_id ? ScanRequests::find($token->request_id) : null);
        $from = (int) ($scan ? $scan->branch_id : $token->branch_id);
        if ($from === (int) $to->id) {
            return response()->json(['success' => false, 'message' => 'The patient is already in ' . $to->name . '.'], 422);
        }

        $moved = DB::transaction(function () use ($scan, $token, $to, $from, $data, $request) {
            $tokens = QueueToken::withoutGlobalScopes()->whereIn('status', ['waiting', 'called', 'serving']);
            if ($scan) $tokens->where('request_id', $scan->id); else $tokens->where('id', $token->id);
            $moved = [];
            foreach ($tokens->get() as $t) {
                $number = (int) QueueToken::withoutGlobalScopes()->where('branch_id', $to->id)->whereDate('day', $t->day)->lockForUpdate()->max('number') + 1;
                $t->forceFill(['branch_id' => $to->id, 'number' => $number, 'room' => null, 'status' => 'waiting', 'called_at' => null, 'serving_at' => null])->save();
                $moved[] = $t->code;
            }
            if ($scan) DB::table('scan_requests')->where('id', $scan->id)->update(['branch_id' => $to->id]);
            DB::table('branch_transfers')->insert([
                'scan_request_id' => $scan ? $scan->id : null, 'queue_token_id' => $token ? $token->id : null,
                'from_branch_id' => $from, 'to_branch_id' => $to->id, 'note' => $data['note'] ?? null,
                'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($scan) \App\Sync\BranchScope::relogRequest((int) $scan->id); // its notes, files and bills must reach the new branch's clinic
            return $moved;
        });

        return response()->json([
            'success' => true,
            'message' => 'Transferred to ' . $to->name . ($moved ? ' (new token ' . implode(', ', $moved) . ').' : '.'),
            'tokens' => $moved,
        ]);
    }

    public function transfers(Request $request, $requestId)
    {
        $scan = ScanRequests::findOrFail($requestId);
        $rows = DB::table('branch_transfers')->where('scan_request_id', $scan->id)->orderByDesc('id')->get();
        $names = Branch::pluck('name', 'id');
        return response()->json(['success' => true, 'transfers' => $rows->map(function ($r) use ($names) {
            return ['from' => $names[$r->from_branch_id] ?? '', 'to' => $names[$r->to_branch_id] ?? '', 'note' => $r->note, 'at' => $r->created_at];
        })]);
    }
}
