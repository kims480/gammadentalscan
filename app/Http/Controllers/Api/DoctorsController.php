<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DoctorClinic;
use App\Models\Doctors;
use App\Models\ScanRequests;
use App\Models\User;
use App\Support\DoctorSearch;
use App\Support\PatientName;
use App\Support\PublicCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Doctors directory.
 *
 * A "doctor" is a user with the DOCTOR role (requests point at users.id through
 * refered_by). The `doctors` table holds the extra profile data, and
 * `doctor_clinics` the clinics. Endpoints take the DCTR code or doctors.id as {doctor}; rows
 * also carry user_id (what requests use as refered_by).
 *
 * Doctors created from New Request / Excel have no login (users.login_enabled = 0).
 */
class DoctorsController extends Controller
{
    const MANAGER_ROLES = ['SUPER_ADMIN', 'DEVELOPER', 'ADMIN'];
    const MAX_IMPORT_ROWS = 2000;
    const ADMIN_ROLES = ['SUPER_ADMIN', 'DEVELOPER'];

    /* ------------------------------------------------------------------ */
    /* helpers                                                            */
    /* ------------------------------------------------------------------ */

    private function isManager(Request $request)
    {
        return $request->user() && $request->user()->hasAnyRole(self::MANAGER_ROLES);
    }

    /** Create/edit/deactivate with a login stay with SUPER_ADMIN and DEVELOPER (as before). */
    private function canManage(Request $request)
    {
        return $request->user() && $request->user()->hasAnyRole(self::ADMIN_ROLES);
    }

    private function forbidden()
    {
        return response()->json(['success' => false, 'message' => 'You are not authorized to access'], 403);
    }

    /** The doctor user behind a doctors.id, or null. */
    private function doctorUser($id)
    {
        $profile = Doctors::withoutGlobalScope('active')->find($id);
        return $profile && $profile->user_id ? User::role('DOCTOR')->find($profile->user_id) : null;
    }

    /** The profile row for a doctor user; created on first use (20 doctors, 11 profile rows at the start). */
    private function profileFor(User $user)
    {
        return PublicCode::ensureDoctor($user);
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
            if (!$p) {
                $p = $this->profileFor($u); // profile rows are created on first use
                $p->setRelation('clinics', collect());
            }
            $clinics = $p->clinics;
            $rows[] = [
                'id' => $p->id,
                'code' => $p->code,
                'user_id' => $u->id,
                'name' => $u->name,
                'name_ar' => $p->name_ar,
                'email' => $this->isPlaceholderEmail($u->email) ? null : $u->email,
                'phone' => $u->phone,
                'whatsapp' => $u->whatsapp,
                'phone2' => $p->phone2,
                'address' => $p->address,
                'notes' => $p->notes,
                'keywords' => $p->keywords,
                'points' => $p->points,
                'active' => (bool) $u->active && (bool) $p->active,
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
                $found[] = ['id' => $r['id'], 'code' => $r['code'] ?? null, 'name' => $r['name'], 'phone' => $r['phone'], 'reason' => $reason];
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

    /** A doctor WITH a login (the original form: email, phone, password). */
    private function storeWithLogin(Request $request)
    {
        if (!$this->canManage($request)) {
            return response()->json(['success' => false, 'Message' => 'Unauthorized'], 403);
        }
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'name_ar' => 'nullable|string|max:255',
            'email' => 'required|email|unique:users,email',
            'phone' => 'required|string|max:50',
            'whatsapp' => 'nullable|string|max:50',
            'password' => 'required|string|min:8',
            'confirm_password' => 'required|same:password',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'Message' => 'Validation failed', 'errors' => $validator->errors()], 422);
        }
        $active = $request->has('active') ? (int) filter_var($request->input('active'), FILTER_VALIDATE_BOOLEAN) : 1;

        $doctor = DB::transaction(function () use ($request, $active) {
            $user = new User();
            $user->name = $request->name;
            $user->email = $request->email;
            $user->password = $request->password; // hashed by mutator
            $user->phone = $request->phone;
            $user->whatsapp = $request->whatsapp;
            $user->active = $active;
            $user->email_verified_at = now();
            $user->save();
            $user->assignRole('DOCTOR');
            return Doctors::create([
                'user_id' => $user->id,
                'name' => $request->name,
                'name_ar' => $request->name_ar,
                'active' => $active,
            ]);
        });

        return response()->json(['success' => true, 'Message' => 'Doctor Registered Successfully', 'doctor' => $doctor], 201);
    }

    public function store(Request $request)
    {
        if ($request->filled('password')) {
            return $this->storeWithLogin($request);
        }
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
        $user = $this->doctorUser($id);
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'No such doctor'], 404);
        }
        $isSelf = $request->user() && (int) $request->user()->id === (int) $user->id;
        if (!$this->isManager($request) && !$isSelf) {
            return $this->forbidden();
        }
        $this->profileFor($user);
        $rows = $this->directory([$user->id]);
        return response()->json(['success' => true, 'doctor' => $this->publicRow($rows[0])], 200);
    }

    /** GET /doctors/me - the signed-in doctor's own profile. */
    public function me(Request $request)
    {
        $user = $request->user();
        if (!$user || !$user->hasRole('DOCTOR')) {
            return response()->json(['success' => false, 'message' => 'No such doctor'], 404);
        }
        return $this->show($request, $this->profileFor($user)->id);
    }

    public function update(Request $request, $id)
    {
        $user = $this->doctorUser($id);
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'No such doctor'], 404);
        }
        $isSelf = $request->user() && (int) $request->user()->id === (int) $user->id;
        $manager = $this->canManage($request);
        if (!$manager && !$isSelf) {
            return $this->forbidden();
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
        if (!$this->canManage($request)) {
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
            return response()->json(['doctor_id' => $doctor->id, 'doctor_name' => $doctor->name, 'patients' => \App\Models\Patient::where('refered_by', $doctor->user_id)->get()], 200);
        }
        return response()->json(['doctor' => 'No Such doctor in our Database', 'message' => 'No Such doctor in our Database', 'patients' => []], 404);
    }

    /** Contact/address/notes/keywords/clinics for the profile panels. */
    private function detailsFor(Doctors $doctor)
    {
        $user = $doctor->user_id ? User::withoutGlobalScopes()->find($doctor->user_id) : null;
        $clinics = DoctorClinic::where('doctor_id', $doctor->id)->orderByDesc('is_primary')->orderBy('id')->get();
        return [
            'phone2' => $doctor->phone2,
            'address' => $doctor->address,
            'notes' => $doctor->notes,
            'keywords' => $doctor->keywords,
            'has_login' => $user ? (bool) $user->login_enabled : false,
            'clinics' => $clinics->map(function ($c) {
                return $c->only('id', 'name', 'address', 'phone', 'notes', 'is_primary');
            })->values()->all(),
        ];
    }

    /**
     * Full profile of one doctor (admin roles only): doctor + user + stats + series + patients + requests.
     * Everything is scoped strictly by refered_by = doctors.user_id.
     */
    public function profile(Request $request, $id)
    {
        $me = $request->user();
        if (!$me || !$me->hasAnyRole(['SUPER_ADMIN', 'DEVELOPER', 'ADMIN'])) {
            return response()->json(['success' => false, 'Message' => 'Unauthorized'], 403);
        }
        $doctor = Doctors::withoutGlobalScopes()->find($id);
        if (!$doctor) {
            return response()->json(['success' => false, 'Message' => 'Doctor not found'], 404);
        }
        $uid = $doctor->user_id;
        $user = $uid ? User::withoutGlobalScopes()->find($uid) : null;

        $lastLogin = null;
        try {
            if ($user) {
                $lastLogin = DB::table('personal_access_tokens')
                    ->where('tokenable_id', $user->id)
                    ->where('tokenable_type', get_class($user))
                    ->max('last_used_at');
            }
        } catch (\Throwable $e) {
            $lastLogin = null;
        }

        $names = [1 => 'Dispatched', 2 => 'Accepted', 3 => 'On-Process', 4 => 'Done', 5 => 'Delivered', 9 => 'Rejected', 10 => 'Canceled'];
        $byStatus = [];
        foreach ($names as $n) {
            $byStatus[$n] = 0;
        }
        $total = 0;
        $monthly = [];
        $patientsOut = [];
        $requestsOut = [];
        $patientsCount = 0;
        $thisMonth = 0;
        $first = null;
        $last = null;

        if ($uid) {
            $reqBase = function () use ($uid) {
                return DB::table('scan_requests')->where('refered_by', $uid)->whereNull('deleted_at');
            };
            foreach ($reqBase()->selectRaw('status, COUNT(*) as c')->groupBy('status')->get() as $row) {
                $n = $names[(int) $row->status] ?? null;
                if ($n) {
                    $byStatus[$n] += (int) $row->c;
                }
                $total += (int) $row->c;
            }
            $agg = $reqBase()->selectRaw('MIN(created_at) as first_at, MAX(created_at) as last_at')->first();
            $first = $agg->first_at ?? null;
            $last = $agg->last_at ?? null;
            $thisMonth = $reqBase()->where('created_at', '>=', Carbon::now()->startOfMonth())->count();

            $start = Carbon::now()->startOfMonth()->subMonths(11);
            $counts = $reqBase()->where('created_at', '>=', $start)
                ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as ym, COUNT(*) as c")
                ->groupBy('ym')->pluck('c', 'ym');
            for ($i = 0; $i < 12; $i++) {
                $d = $start->copy()->addMonths($i);
                $monthly[] = ['month' => $d->format('Y-m'), 'label' => $d->format('M Y'), 'count' => (int) ($counts[$d->format('Y-m')] ?? 0)];
            }

            $patientsCount = DB::table('patients')->where('refered_by', $uid)->whereNull('deleted_at')->count();
            $reqCounts = $reqBase()->selectRaw('patient_id, COUNT(*) as c')->groupBy('patient_id')->pluck('c', 'patient_id');
            $patientsOut = DB::table('patients')->where('refered_by', $uid)->whereNull('deleted_at')
                ->orderByDesc('created_at')->limit(50)
                ->get(['id', 'code', 'name_en', 'name_ar', 'telephone', 'email', 'gender', 'created_at'])
                ->map(function ($p) use ($reqCounts) {
                    $p->display_name = PatientName::display($p->name_ar, $p->name_en);
                    $p->requests_count = (int) ($reqCounts[$p->id] ?? 0);
                    return $p;
                })->values();

            $rows = DB::table('scan_requests as r')
                ->leftJoin('patients as p', 'p.id', '=', 'r.patient_id')
                ->where('r.refered_by', $uid)->whereNull('r.deleted_at')
                ->orderByDesc('r.created_at')->limit(25)
                ->get(['r.id', 'r.rq_num', 'r.patient_id', 'p.code as patient_code', 'p.name_ar', 'p.name_en', 'r.status', 'r.created_at']);
            $requestsOut = $rows->map(function ($r) use ($names) {
                return [
                    'id' => $r->id,
                    'rq_num' => $r->rq_num,
                    'patient_id' => $r->patient_id,
                    'patient_code' => $r->patient_code,
                    'patient_name' => PatientName::display($r->name_ar, $r->name_en),
                    'status' => $names[(int) $r->status] ?? null,
                    'status_id' => (int) $r->status,
                    'created_at' => $r->created_at,
                ];
            })->values();
        }

        return response()->json([
            'doctor' => [
                'id' => $doctor->id,
                'code' => $doctor->code,
                'user_id' => $doctor->user_id,
                'name' => $doctor->name,
                'name_ar' => $doctor->name_ar,
                'active' => (int) $doctor->active,
                'points' => $doctor->points,
                'interstedToRecvMails' => $doctor->interstedToRecvMails,
                'interstedToRecvNot' => $doctor->interstedToRecvNot,
                'photo' => $doctor->photo,
                'created_at' => $doctor->created_at,
            ],
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'whatsapp' => $user->whatsapp,
                'active' => (int) $user->active,
                'email_verified_at' => $user->email_verified_at,
                'created_at' => $user->created_at,
                'last_login_at' => $lastLogin,
            ] : null,
            'stats' => [
                'patients_count' => $patientsCount,
                'requests_total' => $total,
                'requests_by_status' => $byStatus,
                'requests_this_month' => $thisMonth,
                'last_request_at' => $last,
                'first_request_at' => $first,
            ],
            'details' => $this->detailsFor($doctor),
            'series' => ['monthly' => $monthly],
            'patients' => $patientsOut,
            'requests' => $requestsOut,
        ], 200);
    }
}
