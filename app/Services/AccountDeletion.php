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
 * Deletes a person's own account (Google Play: in the app and from a public web page).
 *
 * Everything that identifies the person or lets them sign in is erased. The numbered user row itself stays, blank:
 * patients, scan requests and payments point at it, and removing it would break or cascade into medical and billing
 * records. Those records are never changed here. The DCTR ID also stays, so a request still shows one consistent
 * (nameless) referrer. The change log triggers carry the blanked rows to the clinic PCs like any other edit.
 */
class AccountDeletion
{
    const NAME = 'Deleted account';

    public static function isDeleted(User $user): bool
    {
        return (bool) preg_match('/^deleted-[a-z0-9]{16}@no-login\.invalid$/', (string) $user->email);
    }

    /** @throws ValidationException when this is the only active super admin */
    public function delete(User $user): void
    {
        $email = $user->getRawOriginal('email');
        $photos = [$user->getRawOriginal('photo')];

        DB::transaction(function () use ($user, $email, &$photos) {
            $this->refuseLastSuperAdmin($user);

            $user->tokens()->delete();
            $user->roles()->detach();
            $user->permissions()->detach();
            if (Schema::hasTable('notifications')) {
                DB::table('notifications')->where('user_id', $user->id)->delete();
                $this->nameOutOfStaffNotifications($user);
            }
            if (Schema::hasTable('user_social')) DB::table('user_social')->where('user_id', $user->id)->delete();
            if ($email && Schema::hasTable('password_resets')) DB::table('password_resets')->where('email', $email)->delete();

            foreach (Doctors::withoutGlobalScope('active')->where('user_id', $user->id)->get() as $doctor) {
                $photos[] = $doctor->getRawOriginal('photo');
                if (Schema::hasTable('doctor_clinics')) $doctor->clinics()->delete();
                $this->blank('doctors', $doctor->id, [
                    'name' => self::NAME, 'name_ar' => null, 'whatsapp' => null, 'phone2' => null, 'address' => null,
                    'notes' => null, 'keywords' => null, 'photo' => null, 'active' => 0,
                    'interstedToRecvMails' => 0, 'interstedToRecvNot' => 0,
                ]);
            }

            $this->blank('users', $user->id, [
                'name' => self::NAME,
                // the column is unique and required; the dashboard already hides addresses of this kind
                'email' => 'deleted-' . Str::lower(Str::random(16)) . '@no-login.invalid',
                'email_verified_at' => null,
                'password' => bcrypt(Str::random(64)),
                'remember_token' => null,
                'phone' => null, 'whatsapp' => null, 'photo' => null,
                'active' => 0, 'login_enabled' => 0,
            ]);
        });

        // files go last: a rolled back deletion must not lose them
        foreach (array_unique(array_filter($photos)) as $photo) $this->deletePhoto($photo);
        $user->forgetCachedPermissions();
        Log::info('Account deleted by its owner', ['user' => $user->id]);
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

    /** "Patient: X - Doctor: Y" alerts that the center's team received about this doctor's requests (ScanRequestNotifier). */
    private function nameOutOfStaffNotifications(User $user): void
    {
        $tail = ' - Doctor: ' . $user->name;
        $mine = DB::table('scan_requests')->where('refered_by', $user->id)->pluck('id')->flip();
        if ($mine->isEmpty()) return;
        DB::table('notifications')->where('details', 'like', '%' . addcslashes($tail, '%_\\'))->select('id', 'details', 'more_details')
            ->chunkById(500, function ($rows) use ($tail, $mine) {
                foreach ($rows as $n) {
                    $about = json_decode((string) $n->more_details, true)['request_id'] ?? null;
                    if ($about === null || !isset($mine[$about]) || !str_ends_with($n->details, $tail)) continue;
                    DB::table('notifications')->where('id', $n->id)
                        ->update(['details' => substr($n->details, 0, -strlen($tail)) . ' - Doctor: ' . self::NAME]);
                }
            });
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
