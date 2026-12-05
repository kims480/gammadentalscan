<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Doctors;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class DoctorsController extends Controller
{
    public function __construct()
    {
        # code...
        
        $this->middleware('role:SUPER_ADMIN|DEVELOPER|ADMIN')->only(['index', 'show']);
        // $this->middleware('auth:api'); //, ['except' => ['login', 'signin', 'signup']]
    }

    private function canManage(Request $request)
    {
        $user = $request->user();
        return $user && $user->hasAnyRole(['SUPER_ADMIN', 'DEVELOPER']);
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $doctors = Doctors::get()->each->makeVisible(['created_at', 'user_id']);
        return response()->json(['doctors' => $doctors], 200);
    }

    /**
     * Store a newly created doctor (user + role + doctor row).
     */
    public function store(Request $request)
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

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $doctor = Doctors::find($id);

        return response()->json(['doctor' => $doctor], 200);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function patients($id)
    {
        $doctor = Doctors::withoutGlobalScope('active')->find($id);
        if (is_object($doctor)) {
            $patients = $doctor->patients;

            if (is_object($patients)) {
                return response()->json(['doctor_id' => $doctor->id, 'doctor_name' => $doctor->name, 'patients' => $patients], 200);
            } else {
                return response()->json(['doctor_id' => $doctor->id, 'doctor_name' => $doctor->name, 'patients' => []], 200);
            }
        } else {
            return response()->json(['doctor' => 'No Such doctor in our Database', 'message' => 'No Such doctor in our Database', 'patients' => []], 404);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        if (!$this->canManage($request)) {
            return response()->json(['success' => false, 'Message' => 'Unauthorized'], 403);
        }
        $doctor = Doctors::withoutGlobalScope('active')->find($id);
        if (!$doctor) {
            return response()->json(['success' => false, 'Message' => 'Doctor not found'], 404);
        }
        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|required|string|max:255',
            'name_ar' => 'nullable|string|max:255',
            'whatsapp' => 'nullable|string|max:50',
            'active' => 'sometimes',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'Message' => 'Validation failed', 'errors' => $validator->errors()], 422);
        }
        $data = $request->only(['name', 'name_ar', 'whatsapp']);
        if ($request->has('active')) {
            $data['active'] = (int) filter_var($request->input('active'), FILTER_VALIDATE_BOOLEAN);
        }
        // the doctors table has no whatsapp column: it lives on the linked user only
        $doctor->update(array_diff_key($data, ['whatsapp' => true]));
        if ($doctor->user) {
            $doctor->user->update(array_intersect_key($data, array_flip(['name', 'whatsapp', 'active'])));
        }
        return response()->json(['success' => true, 'Message' => 'Doctor updated successfully', 'doctor' => $doctor], 200);
    }

    /**
     * Deactivate the doctor (patients reference doctors, so no hard delete).
     */
    public function destroy(Request $request, $id)
    {
        if (!$this->canManage($request)) {
            return response()->json(['success' => false, 'Message' => 'Unauthorized'], 403);
        }
        $doctor = Doctors::withoutGlobalScope('active')->find($id);
        if (!$doctor) {
            return response()->json(['success' => false, 'Message' => 'Doctor not found'], 404);
        }
        DB::transaction(function () use ($doctor) {
            $doctor->active = 0;
            $doctor->save();
            if ($doctor->user) {
                $doctor->user->active = 0;
                $doctor->user->save();
            }
        });
        return response()->json(['success' => true, 'Message' => 'Doctor deactivated successfully'], 200);
    }
}
