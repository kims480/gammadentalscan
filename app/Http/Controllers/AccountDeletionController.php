<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountDeletion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Public page where someone deletes their account without the app (the "delete account URL" in Google Play). */
class AccountDeletionController extends Controller
{
    public function show()
    {
        return view('account.delete', ['days' => AccountDeletion::WAIT_DAYS]);
    }

    public function destroy(Request $request, AccountDeletion $deletion)
    {
        $data = $request->validate([
            'email' => 'required|string|email|max:255',
            'password' => 'required|string|max:255',
            'confirm' => 'accepted',
        ], ['confirm.accepted' => 'Tick the box to confirm. / ضع علامة في المربع للتأكيد.']);

        $user = User::where('email', trim($data['email']))->first();
        // same work and same answer whether or not the address has an account
        $ok = Hash::check($data['password'], $user ? $user->password : Hash::make('no such account'));
        if (!$user || !$ok) {
            throw ValidationException::withMessages(['email' => 'The email or password is incorrect. / البريد الإلكتروني أو كلمة المرور غير صحيحة.']);
        }
        $deletion->delete($user);
        return redirect()->route('account.deletion')->with('deleted', true);
    }
}
