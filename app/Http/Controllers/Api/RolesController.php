<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Pricing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;

/** Admin > Roles: who holds which role. What each role may do is fixed by the application. */
class RolesController extends Controller
{
    const ORDER = ['SUPER_ADMIN', 'DEVELOPER', 'ADMIN', 'DOCTOR', 'USER'];

    public function __construct()
    {
        $this->middleware('role:SUPER_ADMIN|DEVELOPER');
    }

    public function index()
    {
        // the table holds a copy of each role per guard; people are assigned the "web" ones
        $roles = Role::where('guard_name', 'web')->get()->sortBy(function ($r) {
            $i = array_search($r->name, self::ORDER, true);
            return $i === false ? 99 : $i;
        })->values();
        $users = User::with('roles')->orderBy('name')->get(['id', 'name', 'email']);
        return response()->json([
            'success' => true,
            'me' => Auth::user()->id,
            'roles' => $roles->map(fn ($r) => [
                'name' => $r->name,
                'prices' => $r->hasPermissionTo(Pricing::PERMISSION),
                'members' => $users->filter(fn ($u) => $u->roles->contains('name', $r->name))
                    ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email])->values(),
            ]),
            'users' => $users->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email]),
        ]);
    }

    /** Whether everyone in a role sees prices. */
    public function prices(Request $request, string $role)
    {
        $data = $request->validate(['granted' => 'required|boolean']);
        if (in_array($role, ['SUPER_ADMIN', 'DEVELOPER'], true)) {
            abort_unless(Auth::user()->hasRole('SUPER_ADMIN'), 403, 'Only a super admin can change this role.');
        }
        $roleModel = Role::where('name', $role)->where('guard_name', 'web')->firstOrFail();
        $data['granted'] ? $roleModel->givePermissionTo(Pricing::PERMISSION) : $roleModel->revokePermissionTo(Pricing::PERMISSION);
        Log::info('Price visibility changed', ['role' => $role, 'granted' => (bool) $data['granted'], 'by' => Auth::user()->id]);
        $name = str_replace('_', ' ', $role);
        return response()->json(['success' => true, 'message' => $name . ($data['granted'] ? ' can now see prices.' : ' no longer sees prices.')]);
    }

    /** Add or remove one person from a role. */
    public function member(Request $request, string $role)
    {
        $data = $request->validate(['user_id' => 'required|integer|exists:users,id', 'member' => 'required|boolean']);
        $roleModel = Role::where('name', $role)->where('guard_name', 'web')->firstOrFail();
        $user = User::findOrFail($data['user_id']);
        $me = Auth::user();

        // only a super admin hands out or takes away the top roles
        if (in_array($role, ['SUPER_ADMIN', 'DEVELOPER'], true)) {
            abort_unless($me->hasRole('SUPER_ADMIN'), 403, 'Only a super admin can change this role.');
        }
        if (!$data['member'] && $role === 'SUPER_ADMIN') {
            abort_if($user->id === $me->id, 422, 'You cannot remove your own super admin role.');
            abort_if(User::role('SUPER_ADMIN')->count() <= 1, 422, 'There must always be one super admin.');
        }
        $data['member'] ? $user->assignRole($roleModel) : $user->removeRole($roleModel);
        \App\Support\PublicCode::ensureDoctor($user);
        Log::info('Role changed', ['user' => $user->id, 'role' => $role, 'member' => (bool) $data['member'], 'by' => $me->id]);
        return response()->json(['success' => true, 'message' => $user->name . ($data['member'] ? ' is now ' : ' is no longer ') . str_replace('_', ' ', $role) . '.']);
    }
}
