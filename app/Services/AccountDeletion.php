<?php

namespace App\Services;

use App\Models\Doctors;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A person deletes their own account (Google Play: in the app and from a public web page).
 *
 * 1. delete(): a soft delete. Signed out everywhere and gone from every list; a super admin can restore it.
 * 2. eraseDue(): WAIT_DAYS later the contact and sign-in details are erased for good. Google Play does not accept an
 *    account that is only disabled.
 *
 * The name and DCTR ID always stay: medical records show who referred the patient. Patients, scan requests, results,
 * messages and billing are never touched. What is said to people about this is in resources/views/account/delete.blade.php
 * and mobile/src/locale/v14.js. The change log triggers carry it all to the clinic PCs like any other edit.
 */
class AccountDeletion
{
    const WAIT_DAYS = 30;
    const ERASED_EMAIL = 'deleted-%@no-login.invalid';

    /** @throws ValidationException when this is the only active super admin */
    public function delete(User $user): void
    {
        DB::transaction(function () use ($user) {
            $this->refuseLastSuperAdmin($user);
            $user->tokens()->delete();
            DB::table('password_resets')->where('email', $user->email)->delete();
            $user->forceFill(['deletion_requested_at' => now()])->save();
            $user->delete();
        });
        Log::info('Account deleted by its owner', ['user' => $user->id]);
        $this->eraseDue(); // does not depend on the hosting's cron alone
    }

    public function isErased(User $user): bool
    {
        return Str::is(str_replace('%', '*', self::ERASED_EMAIL), (string) $user->email);
    }

    /** @throws ValidationException when the details are already erased */
    public function restore(User $user): void
    {
        if ($this->isErased($user)) {
            throw ValidationException::withMessages(['account' => 'The details of this account were erased, so it cannot be restored.']);
        }
        $user->forceFill(['deletion_requested_at' => null]);
        $user->restore();
    }

    /** Erase the accounts whose waiting time is over. Accounts removed by an admin are left alone. */
    public function eraseDue(): int
    {
        $due = User::onlyTrashed()->where('deletion_requested_at', '<=', now()->subDays(self::WAIT_DAYS))
            ->where('email', 'not like', self::ERASED_EMAIL)->get();
        foreach ($due as $user) $this->erase($user);
        return $due->count();
    }

    private function erase(User $user): void
    {
        $photos = [$user->getRawOriginal('photo')];
        DB::transaction(function () use ($user, &$photos) {
            $user->tokens()->delete();
            $user->roles()->detach();
            $user->permissions()->detach();
            DB::table('notifications')->where('user_id', $user->id)->delete();
            if (Schema::hasTable('user_social')) DB::table('user_social')->where('user_id', $user->id)->delete();

            foreach (Doctors::withoutGlobalScope('active')->where('user_id', $user->id)->get() as $doctor) {
                $photos[] = $doctor->getRawOriginal('photo');
                $doctor->clinics()->delete();
                $this->blank('doctors', $doctor->id, [
                    'whatsapp' => null, 'phone2' => null, 'address' => null, 'notes' => null, 'keywords' => null, 'photo' => null,
                    'active' => 0, 'interstedToRecvMails' => 0, 'interstedToRecvNot' => 0,
                ]);
            }
            $this->blank('users', $user->id, [
                // the column is unique and required; the dashboard already hides addresses of this kind
                'email' => str_replace('%', Str::lower(Str::random(16)), self::ERASED_EMAIL),
                'email_verified_at' => null,
                'password' => bcrypt(Str::random(64)),
                'remember_token' => null,
                'phone' => null, 'whatsapp' => null, 'photo' => null,
                'active' => 0, 'login_enabled' => 0,
            ]);
        });
        // files go last: a rolled back erase must not lose them
        foreach (array_unique(array_filter($photos)) as $photo) $this->deletePhoto($photo);
        Log::info('Details of a deleted account erased', ['user' => $user->id]);
    }

    private function refuseLastSuperAdmin(User $user): void
    {
        if (!$user->hasRole('SUPER_ADMIN')) return;
        // locked, so two super admins leaving at the same moment cannot both pass
        $others = User::role('SUPER_ADMIN')->where('active', 1)->lockForUpdate()->pluck('id')->reject(fn ($id) => $id == $user->id);
        if ($others->isEmpty()) {
            throw ValidationException::withMessages([
                'account' => 'You are the only super admin. Make someone else a super admin first, then delete your account.',
            ]);
        }
    }

    private function blank(string $table, $id, array $values): void
    {
        $values = array_intersect_key($values, array_flip(Schema::getColumnListing($table)));
        DB::table($table)->where('id', $id)->update($values + ['updated_at' => now()]);
    }

    private function deletePhoto(string $photo): void
    {
        try {
            if (strpos($photo, 'uploads/users/') === 0) {
                Storage::disk('public')->delete($photo);
            } elseif ($photo !== 'noImage.jpg' && basename($photo) === $photo && is_file(public_path('uploads/' . $photo))) {
                unlink(public_path('uploads/' . $photo)); // photos from the old website
            }
        } catch (\Throwable $e) {
            Log::warning('Could not remove the photo of a deleted account: ' . $e->getMessage());
        }
    }
}
