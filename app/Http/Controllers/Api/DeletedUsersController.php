<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountDeletion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/** Users > Deleted: accounts removed by their owner or by a super admin, and bringing one back. */
class DeletedUsersController extends Controller
{
    public function __construct()
    {
        $this->middleware('role:SUPER_ADMIN');
    }

    public function index(AccountDeletion $deletion)
    {
        $deletion->eraseDue();
        $users = User::onlyTrashed()->with('roles:name,guard_name')->orderByDesc('deleted_at')->get();
        return response()->json(['success' => true, 'users' => $users->map(function ($u) use ($deletion) {
            $erased = $deletion->isErased($u);
            return [
                'id' => $u->id, 'name' => $u->name, 'email' => $erased ? null : $u->email, 'phone' => $u->phone,
                'roles' => $u->roles, 'deleted_at' => $u->deleted_at->toIso8601String(), 'erased' => $erased,
                'erase_on' => $u->deletion_requested_at && !$erased
                    ? Carbon::parse($u->deletion_requested_at)->addDays(AccountDeletion::WAIT_DAYS)->toDateString() : null,
            ];
        })]);
    }

    public function restore($id, AccountDeletion $deletion)
    {
        $user = User::onlyTrashed()->findOrFail($id);
        $deletion->restore($user);
        Log::info('Deleted account restored', ['user' => $user->id, 'by' => Auth::id()]);
        return response()->json(['success' => true, 'message' => $user->name . ' was restored and can sign in again.']);
    }
}
