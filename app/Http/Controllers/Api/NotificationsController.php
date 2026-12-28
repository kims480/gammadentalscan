<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notifications;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class NotificationsController extends Controller
{
    const ADMIN_ROLES = ['SUPER_ADMIN', 'ADMIN', 'DEVELOPER'];

    private function isAdmin(Request $request)
    {
        return $request->user()->hasAnyRole(self::ADMIN_ROLES);
    }

    private function format(Notifications $n, $withUser = false)
    {
        $more = is_array($n->more_details) ? $n->more_details : [];
        $row = [
            'id' => $n->id,
            'title' => $n->name,
            'body' => $n->details,
            'type' => $more['type'] ?? 'system',
            'link' => $more['link'] ?? null,
            'request_id' => $more['request_id'] ?? null,
            'rq_num' => $more['rq_num'] ?? null,
            'patient' => $more['patient'] ?? null,
            'read' => $n->read_at !== null,
            'read_at' => $n->read_at ? $n->read_at->toIso8601String() : null,
            'created_at' => $n->created_at ? $n->created_at->toIso8601String() : null,
        ];
        if ($withUser) {
            $row['user_id'] = $n->user_id;
            $row['user_name'] = optional($n->user)->name;
        }
        return $row;
    }

    private function meta($p)
    {
        return [
            'total' => $p->total(),
            'current_page' => $p->currentPage(),
            'per_page' => $p->perPage(),
            'last_page' => $p->lastPage(),
        ];
    }

    private function unread($userId)
    {
        return Notifications::where('user_id', $userId)->whereNull('read_at')->count();
    }

    /**
     * Current user's notifications (paginated, latest first).
     */
    public function index(Request $request)
    {
        $uid = $request->user()->id;
        $q = Notifications::where('user_id', $uid);

        $status = $request->query('status', 'all');
        if ($status === 'unread') $q->whereNull('read_at');
        if ($status === 'read') $q->whereNotNull('read_at');
        if ($request->filled('type')) $q->where('more_details->type', $request->query('type'));
        if ($request->filled('q')) {
            $term = '%' . $request->query('q') . '%';
            $q->where(function ($w) use ($term) {
                $w->where('name', 'like', $term)->orWhere('details', 'like', $term);
            });
        }
        if ($request->filled('from')) $q->whereDate('created_at', '>=', $request->query('from'));
        if ($request->filled('to')) $q->whereDate('created_at', '<=', $request->query('to'));

        $perPage = max(1, min(100, (int) $request->query('per_page', 10)));
        $p = $q->orderBy('id', 'desc')->paginate($perPage);

        return response()->json([
            'data' => collect($p->items())->map(function ($n) {
                return $this->format($n);
            })->values(),
            'meta' => $this->meta($p),
            'unread_count' => $this->unread($uid),
        ]);
    }

    /**
     * Admin: send a notification to roles and/or users.
     */
    public function store(Request $request)
    {
        if (!$this->isAdmin($request)) {
            return response()->json(['message' => 'You are not authorized for this action'], 403);
        }
        $data = $request->validate([
            'title' => 'required|string|max:200',
            'body' => 'nullable|string|max:250',
            'link' => 'nullable|string|max:250',
            'roles' => 'nullable|array',
            'roles.*' => 'string',
            'user_ids' => 'nullable|array',
            'user_ids.*' => 'integer',
        ]);
        $roles = $data['roles'] ?? [];
        $ids = $data['user_ids'] ?? [];
        if (!$roles && !$ids) {
            return response()->json([
                'message' => 'The given data was invalid.',
                'errors' => ['roles' => ['Choose at least one role or user']],
            ], 422);
        }

        $users = collect();
        if ($roles) $users = $users->merge(User::role($roles)->where('active', 1)->get());
        if ($ids) $users = $users->merge(User::whereIn('id', $ids)->where('active', 1)->get());
        $users = $users->unique('id')->values();

        $more = ['type' => 'system'];
        if (!empty($data['link'])) $more['link'] = $data['link'];
        $title = $data['title'];
        $body = $data['body'] ?? '';
        foreach ($users as $u) {
            Notifications::create(['name' => $title, 'details' => $body, 'user_id' => $u->id, 'more_details' => $more]);
        }

        $emails = $users->filter(function ($u) {
            return !empty($u->email);
        })->map(function ($u) {
            return ['email' => $u->email, 'name' => $u->name];
        })->values()->all();
        if ($emails) {
            dispatch(function () use ($emails, $title, $body) {
                $html = '<div style="font-family:Verdana,sans-serif"><h3 style="background:darkgreen;color:#fff;padding:10px">GAMMA Dental Scan</h3><h4>'
                    . e($title) . '</h4><p>' . e($body) . '</p></div>';
                foreach ($emails as $r) {
                    try {
                        Mail::html($html, function ($m) use ($r, $title) {
                            $m->to($r['email'], $r['name'])->subject($title);
                        });
                    } catch (\Throwable $e) {
                        Log::warning('Broadcast mail failed for ' . $r['email'] . ': ' . $e->getMessage());
                    }
                }
            })->afterResponse();
        }

        return response()->json(['success' => true, 'recipients' => $users->count()], 201);
    }

    /**
     * Admin: everyone's notifications.
     */
    public function all(Request $request)
    {
        if (!$this->isAdmin($request)) {
            return response()->json(['message' => 'You are not authorized for this action'], 403);
        }
        $q = Notifications::with('user:id,name');
        if ($request->filled('user_id')) $q->where('user_id', (int) $request->query('user_id'));
        $perPage = max(1, min(100, (int) $request->query('per_page', 10)));
        $p = $q->orderBy('id', 'desc')->paginate($perPage);
        return response()->json([
            'data' => collect($p->items())->map(function ($n) {
                return $this->format($n, true);
            })->values(),
            'meta' => $this->meta($p),
        ]);
    }

    public function show(Request $request, $id)
    {
        $n = Notifications::where('user_id', $request->user()->id)->findOrFail($id);
        return response()->json($this->format($n));
    }

    /**
     * Mark one notification as read.
     */
    public function update(Request $request, $id)
    {
        $uid = $request->user()->id;
        $n = Notifications::where('user_id', $uid)->findOrFail($id);
        if (!$n->read_at) {
            $n->read_at = now();
            $n->save();
        }
        return response()->json(['success' => true, 'notification' => $this->format($n), 'unread_count' => $this->unread($uid)]);
    }

    public function markAllRead(Request $request)
    {
        $uid = $request->user()->id;
        Notifications::where('user_id', $uid)->whereNull('read_at')->update(['read_at' => now()]);
        return response()->json(['success' => true, 'unread_count' => 0]);
    }

    public function bulk(Request $request)
    {
        $data = $request->validate([
            'action' => 'required|in:read,unread,delete',
            'ids' => 'required|array',
            'ids.*' => 'integer',
        ]);
        $uid = $request->user()->id;
        $q = Notifications::where('user_id', $uid)->whereIn('id', $data['ids']);
        if ($data['action'] === 'read') $q->update(['read_at' => now()]);
        elseif ($data['action'] === 'unread') $q->update(['read_at' => null]);
        else $q->delete();
        return response()->json(['success' => true, 'unread_count' => $this->unread($uid)]);
    }

    public function deleteRead(Request $request)
    {
        $uid = $request->user()->id;
        Notifications::where('user_id', $uid)->whereNotNull('read_at')->delete();
        return response()->json(['success' => true, 'unread_count' => $this->unread($uid)]);
    }

    /**
     * Delete own notification (admins may delete any).
     */
    public function destroy(Request $request, $id)
    {
        $q = Notifications::where('id', $id);
        if (!$this->isAdmin($request)) $q->where('user_id', $request->user()->id);
        $n = $q->firstOrFail();
        $n->delete();
        return response()->json(['success' => true, 'unread_count' => $this->unread($request->user()->id)]);
    }
}
