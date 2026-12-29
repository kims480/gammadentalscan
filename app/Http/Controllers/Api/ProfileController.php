<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Own-account profile. Never touches roles, permissions, active flag or email.
 */
class ProfileController extends Controller
{
    private function doctorRow($user)
    {
        return $user->doctors()->withoutGlobalScope('active')->first();
    }

    private function photoUrl($photo)
    {
        if (!$photo || $photo === 'noImage.jpg') return null;
        if (strpos($photo, '/') !== false) return Storage::disk('public')->url($photo);
        return url('uploads/' . $photo);
    }

    private function payload($user)
    {
        $user->refresh();
        $doctor = $this->doctorRow($user);
        $out = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'whatsapp' => $user->whatsapp,
            'photo' => $this->photoUrl($user->photo),
            'roles' => $user->roles->pluck('name'),
            'active' => $user->active,
            'created_at' => $user->created_at ? $user->created_at->toIso8601String() : null,
            'doctor' => null,
        ];
        if ($doctor) {
            $out['doctor'] = [
                'code' => $doctor->code,
                'name_ar' => $doctor->name_ar,
                'points' => $doctor->points,
                'interstedToRecvMails' => (bool) $doctor->interstedToRecvMails,
                'interstedToRecvNot' => (bool) $doctor->interstedToRecvNot,
            ];
        }
        return $out;
    }

    public function show(Request $request)
    {
        return response()->json(['success' => true, 'profile' => $this->payload($request->user())]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:15',
            'whatsapp' => 'nullable|string|max:15',
            'name_ar' => 'nullable|string|max:255',
            'interstedToRecvMails' => 'nullable|in:0,1,true,false',
            'interstedToRecvNot' => 'nullable|in:0,1,true,false',
            'photo' => 'nullable|image|max:2048',
        ]);

        $user->name = $data['name'];
        if ($request->has('phone')) $user->phone = $data['phone'] ?? null;
        if ($request->has('whatsapp')) $user->whatsapp = $data['whatsapp'] ?? null;

        if ($request->hasFile('photo')) {
            $file = $request->file('photo');
            $fileName = 'u' . $user->id . '_' . Str::random(10) . '.' . ($file->guessExtension() ?: 'jpg');
            $path = Storage::disk('public')->putFileAs('uploads/users', $file, $fileName);
            if ($path) {
                $old = $user->photo;
                $user->photo = $path;
                if ($old && strpos($old, 'uploads/users/') === 0) {
                    Storage::disk('public')->delete($old);
                }
            }
        }
        $user->save();

        $doctor = $this->doctorRow($user);
        if ($doctor) {
            $doctor->name = $data['name'];
            if ($request->has('name_ar')) $doctor->name_ar = $data['name_ar'] ?? null;
            foreach (['interstedToRecvMails', 'interstedToRecvNot'] as $flag) {
                if ($request->has($flag)) {
                    $doctor->$flag = filter_var($request->input($flag), FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
                }
            }
            $doctor->save();
        }

        return response()->json(['success' => true, 'message' => 'Profile updated', 'profile' => $this->payload($user)]);
    }

    /** My dashboard theme; the names match THEMES in resources/js/layouts/theme.js. */
    public function theme(Request $request)
    {
        $data = $request->validate(['theme' => 'required|in:light,dark,glass']);
        $user = $request->user();
        $user->theme = $data['theme'];
        $user->save();
        return response()->json(['success' => true, 'theme' => $user->theme]);
    }

    public function password(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);
        $user = $request->user();
        if (!Hash::check($data['current_password'], $user->password)) {
            return response()->json([
                'message' => 'The given data was invalid.',
                'errors' => ['current_password' => ['The current password is incorrect']],
            ], 422);
        }
        // User::setPasswordAttribute hashes the value
        $user->password = $data['password'];
        $user->save();
        return response()->json(['success' => true, 'message' => 'Password changed']);
    }

    /** Delete my own account (see AccountDeletion for what goes, when, and what stays). */
    public function destroy(Request $request, \App\Services\AccountDeletion $deletion)
    {
        $data = $request->validate(['current_password' => 'required|string']);
        $user = $request->user();
        if (!Hash::check($data['current_password'], $user->password)) {
            return response()->json([
                'message' => 'The given data was invalid.',
                'errors' => ['current_password' => ['The current password is incorrect']],
            ], 422);
        }
        $deletion->delete($user);
        return response()->json(['success' => true, 'message' => 'Account deleted']);
    }
}
