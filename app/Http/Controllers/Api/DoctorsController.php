<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DoctorClinic;
use App\Models\Doctors;
use App\Models\ScanRequests;
use App\Models\User;
use App\Support\DoctorSearch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Doctors directory.
 *
 * A "doctor" is a user with the DOCTOR role (requests point at users.id through
 * refered_by). The `doctors` table holds the extra profile data, and
 * `doctor_clinics` the clinics. Every endpoint takes the USER id as {doctor}.
 *
 * Doctors created from New Request / Excel have no login (users.login_enabled = 0).
 */
class DoctorsController extends Controller
{
    const MANAGER_ROLES = ['SUPER_ADMIN', 'DEVELOPER', 'ADMIN'];
    const MAX_IMPORT_ROWS = 2000;

    /* ------------------------------------------------------------------ */
    /* helpers                                                            */
    /* ------------------------------------------------------------------ */

    private function isManager(Request $request)
    {
        return $request->user() && $request->user()->hasAnyRole(self::MANAGER_ROLES);
    }

    private function forbidden()
    {
        return response()->json(['success' => false, 'message' => 'You are not authorized to access'], 403);
    }

    /** Doctor users, or fail. */
    private function doctorUser($id)
    {
        return User::role('DOCTOR')->find($id);
    }

    /** The profile row for a doctor user; created on first use (20 doctors, 11 profile rows at the start). */
    private function profileFor(User $user)
    {
        $profile = Doctors::withoutGlobalScope('active')->where('user_id', $user->id)->first();
        if (!$profile) {
            $profile = Doctors::withoutGlobalScope('active')->create([
                'user_id' => $user->id,
                'name' => $user->name,
                'active' => 1,
            ]);
        }
        return $profile;
    }

    /** Phone as typed, but with Arabic digits converted and whitespace trimmed. */
    private function cleanPhone($v)
    {
        $v = trim(DoctorSearch::digits((string) $v));
        return $v === '' ? null : mb_substr($v, 0, 40);
    }

    private function blank($v)
    {
        $v = is_string($v) ? trim($v) : $v;
        return ($v === '' || $v === null) ? null : $v;
    }

    /** Every doctor as a flat array - the shape DoctorSearch and the UI work with. */
    private function directory($onlyUserIds = null)
    {
        $users = User::role('DOCTOR')
            ->when($onlyUserIds, function ($q) use ($onlyUserIds) {
                $q->whereIn('users.id', $onlyUserIds);
            })
            ->get(['users.id', 'users.name', 'users.email', 'users.phone', 'users.whatsapp', 'users.active', 'users.login_enabled', 'users.created_at']);
        $ids = $users->pluck('id')->all();
        if (!$ids) {
            return [];
        }

        $profiles = Doctors::withoutGlobalScope('active')->with('clinics')
            ->whereIn('user_id', $ids)->get()->keyBy('user_id');

        $stats = ScanRequests::select('refered_by', DB::raw('count(*) as c'), DB::raw('max(created_at) as last_at'))
            ->whereIn('refered_by', $ids)->groupBy('refered_by')->get()->keyBy('refered_by');

        $rows = [];
        foreach ($users as $u) {
            $p = $profiles->get($u->id);
            $clinics = $p ? $p->clinics : collect();
            $rows[] = [
                'id' => $u->id,
                'doctor_id' => $p ? $p->id : null,
                'name' => $u->name,
                'name_ar' => $p ? $p->name_ar : null,
                'email' => $this->isPlaceholderEmail($u->email) ? null : $u->email,
                'phone' => $u->phone,
                'whatsapp' => $u->whatsapp,
                'phone2' => $p ? $p->phone2 : null,
                'address' => $p ? $p->address : null,
                'notes' => $p ? $p->notes : null,
                'keywords' => $p ? $p->keywords : null,
                'points' => $p ? $p->points : null,
                'active' => (bool) $u->active && (!$p || (bool) $p->active),
                'has_login' => (bool) $u->login_enabled,
                'created_at' => $u->created_at ? $u->created_at->toDateTimeString() : null,
                'requests_count' => (int) optional($stats->get($u->id))->c,
                'last_request_at' => optional($stats->get($u->id))->last_at,
                'clinics' => $clinics->map(function ($c) {
                    return $c->only('id', 'name', 'address', 'phone', 'notes', 'is_primary');
                })->values()->all(),
                // flattened for searching only
                'clinics_text' => $clinics->map(function ($c) {
                    return $c->name . ' ' . $c->address . ' ' . $c->notes;
                })->implode(' '),
                'clinics_phones' => $clinics->pluck('phone')->implode(' '),
            ];
        }
        return $rows;
    }

    private function isPlaceholderEmail($email)
    {
        return (bool) preg_match('/@no-login\.invalid$/i', (string) $email);
    }

    private function publicRow(array $row)
    {
        unset($row['clinics_text'], $row['clinics_phones']);
        return $row;
    }

    /** Doctors that look like the given data (same phone / email / name). */
    private function findDuplicates(array $d, array $directory)
    {
        $keys = array_filter([
            DoctorSearch::phoneKey($d['phone'] ?? ''),
            DoctorSearch::phoneKey($d['whatsapp'] ?? ''),
            DoctorSearch::phoneKey($d['phone2'] ?? ''),
        ]);
        $email = mb_strtolower(trim($d['email'] ?? ''));
        $name = DoctorSearch::text($d['name'] ?? '');

        $found = [];
        foreach ($directory as $r) {
            $reason = null;
            foreach (['phone', 'whatsapp', 'phone2'] as $f) {
                $k = DoctorSearch::phoneKey($r[$f] ?? '');
                if ($k !== '' && in_array($k, $keys, true)) {
                    $reason = 'phone';
                }
            }
            if (!$reason && $email !== '' && mb_strtolower((string) $r['email']) === $email) {
                $reason = 'email';
            }
            if (!$reason && $name !== '' && (DoctorSearch::text($r['name']) === $name || DoctorSearch::text($r['name_ar']) === $name)) {
                $reason = 'name';
            }
            if ($reason) {
                $found[] = ['id' => $r['id'], 'name' => $r['name'], 'phone' => $r['phone'], 'reason' => $reason];
            }
        }
        return $found;
    }

    private function rules($creating, $userId = null)
    {
        return [
            'name' => ($creating ? 'required|' : 'sometimes|required|') . 'string|max:255',
            'name_ar' => 'nullable|string|max:255',
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => 'nullable|string|max:40',
            'whatsapp' => 'nullable|string|max:40',
            'phone2' => 'nullable|string|max:40',
            'address' => 'nullable|string|max:500',
            'notes' => 'nullable|string|max:5000',
            'keywords' => 'nullable|string|max:500',
            'clinics' => 'nullable|array|max:30',
            'clinics.*.id' => 'nullable|integer',
            'clinics.*.name' => 'nullable|string|max:255',
            'clinics.*.address' => 'nullable|string|max:500',
            'clinics.*.phone' => 'nullable|string|max:40',
            'clinics.*.notes' => 'nullable|string|max:2000',
            'clinics.*.is_primary' => 'nullable|boolean',
        ];
    }

    private function emailTaken($email, $exceptUserId = null)
    {
        return User::withTrashed()->where('email', $email)
            ->when($exceptUserId, function ($q) use ($exceptUserId) {
                $q->where('id', '!=', $exceptUserId);
            })->exists();
    }

    /** Replace the clinics of a doctor with the submitted list (keeps ids that are sent back). */
    private function syncClinics(Doctors $profile, array $clinics)
    {
        $keep = [];
        foreach ($clinics as $c) {
            $data = [
                'name' => $this->blank($c['name'] ?? null),
                'address' => $this->blank($c['address'] ?? null),
                'phone' => $this->cleanPhone($c['phone'] ?? null),
                'notes' => $this->blank($c['notes'] ?? null),
                'is_primary' => !empty($c['is_primary']),
            ];
            if (!$data['name'] && !$data['address'] && !$data['phone']) {
                continue; // empty row
            }
            $existing = !empty($c['id']) ? DoctorClinic::where('doctor_id', $profile->id)->find($c['id']) : null;
            if ($existing) {
                $existing->update($data);
                $keep[] = $existing->id;
            } else {
                $keep[] = $profile->clinics()->create($data)->id;
            }
        }
        DoctorClinic::where('doctor_id', $profile->id)->whereNotIn('id', $keep ?: [0])->delete();
    }

    /** Creates user (no login) + profile + clinics. Caller wraps in a transaction. */
    private function createDoctor(array $d, $source)
    {
        $email = $this->blank($d['email'] ?? null) ?: 'doctor-' . Str::lower(Str::random(12)) . '@no-login.invalid';

        $user = new User();
        $user->fill([
            'name' => trim($d['name']),
            'email' => $email,
            'password' => Str::random(40),
            'phone' => $this->cleanPhone($d['phone'] ?? null),
            'whatsapp' => $this->cleanPhone($d['whatsapp'] ?? null),
            // 1, not true: User::setActiveAttribute stores 0 for a boolean true (true == "false" in PHP)
            'active' => 1,
        ]);
        $user->login_enabled = false;
        $user->save();
        $user->assignRole('DOCTOR');

        $profile = Doctors::withoutGlobalScope('active')->create([
            'user_id' => $user->id,
            'name' => $user->name,
            'name_ar' => $this->blank($d['name_ar'] ?? null),
            'active' => 1,
            'phone2' => $this->cleanPhone($d['phone2'] ?? null),
            'address' => $this->blank($d['address'] ?? null),
            'notes' => $this->blank($d['notes'] ?? null),
            'keywords' => $this->blank($d['keywords'] ?? null),
            'source' => $source,
        ]);
        if (!empty($d['clinics'])) {
            $this->syncClinics($profile, $d['clinics']);
        }
        return $user;
    }

    /* ------------------------------------------------------------------ */
    /* endpoints                                                          */
    /* ------------------------------------------------------------------ */

    /**
     * GET /doctors?q=&sort=&dir=
     * q: free text, keywords separated by space/comma; every keyword must match
     *    (name, Arabic name, phone/whatsapp, email, address, notes, keywords, clinics).
     */
    public function index(Request $request)
    {
        if (!$this->isManager($request)) {
            return $this->forbidden();
        }
        $rows = DoctorSearch::run(
            $this->directory(),
            (string) $request->query('q', ''),
            $request->query('sort'),
            (string) $request->query('dir', 'asc')
        );
        return response()->json([
            'doctors' => array_map([$this, 'publicRow'], $rows),
            'total' => count($rows),
        ], 200);
    }

    public function store(Request $request)
    {
        if (!$this->isManager($request)) {
            return $this->forbidden();
        }
        $data = $request->validate($this->rules(true));

        if (!empty($data['email']) && $this->emailTaken($data['email'])) {
            return response()->json(['message' => 'The given data was invalid.', 'errors' => ['email' => ['This email is already used.']]], 422);
        }

        if (!$request->boolean('force')) {
            $dups = $this->findDuplicates($data, $this->directory());
            if ($dups) {
                return response()->json([
                    'success' => false,
                    'message' => 'A doctor with the same phone, email or name already exists.',
                    'duplicates' => $dups,
                ], 409);
            }
        }

        $user = DB::transaction(function () use ($data, $request) {
            return $this->createDoctor($data, $request->input('source') === 'request' ? 'request' : 'manual');
        });

        $row = $this->directory([$user->id])[0];
        return response()->json(['success' => true, 'doctor' => $this->publicRow($row)], 201);
    }

    public function show(Request $request, $id)
    {
        $isSelf = $request->user() && (int) $request->user()->id === (int) $id;
        if (!$this->isManager($request) && !$isSelf) {
            return $this->forbidden();
        }
        $user = $this->doctorUser($id);
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'No such doctor'], 404);
        }
        $this->profileFor($user);
        $rows = $this->directory([$user->id]);
        return response()->json(['success' => true, 'doctor' => $this->publicRow($rows[0])], 200);
    }

    /** GET /doctors/me - the signed-in doctor's own profile. */
    public function me(Request $request)
    {
        return $this->show($request, optional($request->user())->id);
    }

    public function update(Request $request, $id)
    {
        $isSelf = $request->user() && (int) $request->user()->id === (int) $id;
        $manager = $this->isManager($request);
        if (!$manager && !$isSelf) {
            return $this->forbidden();
        }
        $user = $this->doctorUser($id);
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'No such doctor'], 404);
        }
        $data = $request->validate($this->rules(false));

        if (array_key_exists('email', $data) && $this->blank($data['email']) && $this->emailTaken($data['email'], $user->id)) {
            return response()->json(['message' => 'The given data was invalid.', 'errors' => ['email' => ['This email is already used.']]], 422);
        }

        DB::transaction(function () use ($request, $data, $user, $manager) {
            $profile = $this->profileFor($user);

            if (isset($data['name'])) {
                $user->name = trim($data['name']);
                $profile->name = $user->name;
            }
            // Doctors with a login keep their login email unless an admin changes it.
            if (array_key_exists('email', $data) && $this->blank($data['email']) && ($manager || !$user->login_enabled)) {
                $user->email = $data['email'];
            }
            foreach (['phone', 'whatsapp'] as $f) {
                if (array_key_exists($f, $data)) {
                    $user->{$f} = $this->cleanPhone($data[$f]);
                }
            }
            if ($manager) {
                if ($request->has('active')) {
                    $flag = $request->boolean('active') ? 1 : 0; // ints: see createDoctor()
                    $user->active = $flag;
                    $profile->active = $flag;
                }
            }
            $user->save();

            if (array_key_exists('name_ar', $data)) {
                $profile->name_ar = $this->blank($data['name_ar']);
            }
            if (array_key_exists('phone2', $data)) {
                $profile->phone2 = $this->cleanPhone($data['phone2']);
            }
            foreach (['address', 'notes', 'keywords'] as $f) {
                if (array_key_exists($f, $data)) {
                    $profile->{$f} = $this->blank($data[$f]);
                }
            }
            $profile->save();

            if (array_key_exists('clinics', $data)) {
                $this->syncClinics($profile, $data['clinics'] ?? []);
            }
        });

        $rows = $this->directory([$user->id]);
        return response()->json(['success' => true, 'doctor' => $this->publicRow($rows[0])], 200);
    }

    /** Doctors are never hard-deleted: their requests must keep a doctor. This deactivates. */
    public function destroy(Request $request, $id)
    {
        if (!$this->isManager($request)) {
            return $this->forbidden();
        }
        $user = $this->doctorUser($id);
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'No such doctor'], 404);
        }
        $user->active = 0;
        $user->save();
        $this->profileFor($user)->update(['active' => 0]);
        return response()->json(['success' => true, 'message' => 'Doctor deactivated'], 200);
    }

    /**
     * POST /doctors/import
     * rows: [{name, name_ar, email, phone, whatsapp, phone2, address, notes, keywords,
     *         clinic_name, clinic_address, clinic_phone}]  (the Excel file is parsed in the browser)
     * dry_run=1 returns what would happen without writing.
     * Existing doctors (same phone / email / name) are never overwritten: only blank fields are filled.
     */
    public function import(Request $request)
    {
        if (!$this->isManager($request)) {
            return $this->forbidden();
        }
        $request->validate([
            'rows' => 'required|array|min:1|max:' . self::MAX_IMPORT_ROWS,
        ]);
        $dry = $request->boolean('dry_run');
        $directory = $this->directory();
        $report = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'errors' => [], 'rows' => []];

        $run = function () use ($request, &$directory, &$report, $dry) {
            foreach ($request->input('rows') as $n => $raw) {
                $line = $n + 1;
                $d = is_array($raw) ? $raw : [];
                $d['name'] = trim((string) ($d['name'] ?? ''));
                if ($d['name'] === '') {
                    $report['skipped']++;
                    $report['errors'][] = ['row' => $line, 'message' => 'Name is empty'];
                    continue;
                }
                if (!empty($d['email']) && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
                    $d['email'] = null; // a bad email is not worth losing the doctor for
                }
                $d['clinics'] = [];
                if (!empty($d['clinic_name']) || !empty($d['clinic_address']) || !empty($d['clinic_phone'])) {
                    $d['clinics'][] = [
                        'name' => $d['clinic_name'] ?? null,
                        'address' => $d['clinic_address'] ?? null,
                        'phone' => $d['clinic_phone'] ?? null,
                    ];
                }

                $match = $this->findDuplicates($d, $directory);
                if (!$match) {
                    if (!empty($d['email']) && $this->emailTaken($d['email'])) {
                        $d['email'] = null;
                    }
                    if ($dry) {
                        $directory[] = ['id' => -$line, 'name' => $d['name'], 'name_ar' => $d['name_ar'] ?? null, 'email' => $d['email'] ?? null,
                            'phone' => $d['phone'] ?? null, 'whatsapp' => $d['whatsapp'] ?? null, 'phone2' => $d['phone2'] ?? null];
                    } else {
                        $user = $this->createDoctor($d, 'excel');
                        $directory = array_merge($directory, $this->directory([$user->id]));
                    }
                    $report['created']++;
                    $report['rows'][] = ['row' => $line, 'name' => $d['name'], 'result' => 'created'];
                    continue;
                }

                // existing doctor: fill blanks only
                $existing = $match[0];
                $changed = false;
                if (!$dry && $existing['id'] > 0) {
                    $user = $this->doctorUser($existing['id']);
                    $profile = $user ? $this->profileFor($user) : null;
                    if ($user && $profile) {
                        foreach (['phone', 'whatsapp'] as $f) {
                            if (!$this->blank($user->{$f}) && $this->blank($d[$f] ?? null)) {
                                $user->{$f} = $this->cleanPhone($d[$f]);
                                $changed = true;
                            }
                        }
                        if ($user->isDirty()) {
                            $user->save();
                        }
                        foreach (['name_ar', 'address', 'notes', 'keywords'] as $f) {
                            // fill only when the doctor has nothing there and the file has something
                            if (!$this->blank($profile->{$f}) && $this->blank($d[$f] ?? null)) {
                                $profile->{$f} = $this->blank($d[$f]);
                                $changed = true;
                            }
                        }
                        if (!$this->blank($profile->phone2) && $this->blank($d['phone2'] ?? null)) {
                            $profile->phone2 = $this->cleanPhone($d['phone2']);
                            $changed = true;
                        }
                        if ($profile->isDirty()) {
                            $profile->save();
                        }
                        // a clinic from the file that the doctor does not have yet
                        foreach ($d['clinics'] as $c) {
                            $has = $profile->clinics()->get()->contains(function ($x) use ($c) {
                                return DoctorSearch::text($x->name . ' ' . $x->address) === DoctorSearch::text(($c['name'] ?? '') . ' ' . ($c['address'] ?? ''));
                            });
                            if (!$has) {
                                $profile->clinics()->create([
                                    'name' => $this->blank($c['name'] ?? null),
                                    'address' => $this->blank($c['address'] ?? null),
                                    'phone' => $this->cleanPhone($c['phone'] ?? null),
                                ]);
                                $changed = true;
                            }
                        }
                    }
                } else {
                    $changed = true; // dry run: assume it may fill something
                }
                $report[$changed ? 'updated' : 'unchanged']++;
                $report['rows'][] = ['row' => $line, 'name' => $d['name'], 'result' => $changed ? 'updated' : 'unchanged', 'matched' => $existing['name'], 'reason' => $existing['reason']];
            }
        };

        if ($dry) {
            $run();
        } else {
            DB::transaction($run);
        }
        $report['dry_run'] = $dry;
        return response()->json($report, 200);
    }

    /**
     * Patients referred by a doctor (kept from the previous controller).
     */
    public function patients($id)
    {
        $doctor = Doctors::withoutGlobalScope('active')->find($id);
        if (is_object($doctor)) {
            return response()->json(['doctor_id' => $doctor->id, 'doctor_name' => $doctor->name, 'patients' => $doctor->patients], 200);
        }
        return response()->json(['doctor' => 'No Such doctor in our Database', 'message' => 'No Such doctor in our Database', 'patients' => []], 404);
    }
}
