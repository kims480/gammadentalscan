<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Patient;
use Exception;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response as HttpFoundationResponse;
use Illuminate\Support\Facades\Validator;

class PatientController extends Controller
{
    public function __construct()
    {
        // staff only: the plain USER role has no access to patient data
        $this->middleware('role:SUPER_ADMIN|DEVELOPER|ADMIN|DOCTOR');
        $this->middleware('role:SUPER_ADMIN|DEVELOPER|ADMIN')->only(['destroy', 'force_destroy', 'restore']);
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        //
        $query = Patient::with(['user' => function ($q) {
            $q->select('id', 'name')->with('doctorProfile:id,user_id,code');
        }])->orderBy('created_at', 'desc');
        if (! request()->user()->hasAnyRole(['SUPER_ADMIN', 'DEVELOPER', 'ADMIN'])) {
            $query->where('refered_by', request()->user()->id); // doctors only see their own patients
        }
        $Patient = $query->get();
        return response()->json($Patient);
    }
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function getPatientList()
    {
        //
        $query = Patient::select('id', 'code', 'name_en', 'name_ar')->orderBy('created_at', 'desc');
        if (! request()->user()->hasAnyRole(['SUPER_ADMIN', 'DEVELOPER', 'ADMIN'])) {
            $query->where('refered_by', request()->user()->id); // doctors only see their own patients
        }
        $patient = $query->get();
        $patientList = $patient->toBase()->map(function ($value, $key) {
            return ['id' => $value['id'], 'code' => $value['code'], 'name' => $value->label(), 'name_ar' => $value['name_ar'], 'name_en' => $value['name_en']];
        });
        $patient = $patient->keyBy('id');
        $patient = $patient->all();
        return response()->json(['patients' => $patientList, 'list' => array_values($patient)], 201);
    }
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function checkPatientMail($mail)
    {
        //
        $patient = Patient::select('email')->where('email', $mail)->get();
        if (count($patient) > 0) {

            return response()->json(['message' => 'This Mail Already exist before', 'success' => false], 201);
        }
        return response()->json(['message' => "Available Mail", 'success' => true], 201);
    }
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function checkPatientPhone($phone)
    {
        //
        $patient = Patient::select('telephone')->where('telephone', $phone)->get();
        if (count($patient) > 0) {

            return response()->json(['message' => 'This Phone Already exist before', 'success' => false], 201);
        }
        return response()->json(['message' => "Available Phone", 'success' => true], 201);
    }
    /**
     * Display a listing of the resource of specifc doctor.
     *
     * @return \Illuminate\Http\Response
     */
    public function getPatientListOfDoctor($doctorId = null)
    {
        //
        if (! request()->user()->hasAnyRole(['SUPER_ADMIN', 'DEVELOPER', 'ADMIN'])) {
            $doctorId = null; // doctors can only list their own patients
        }
        $patient = Patient::select('id', 'code', 'name_en', 'name_ar', 'gender', 'created_at', 'telephone', 'dob', 'email')->where('refered_by', $doctorId != null ? $doctorId : Auth::user()->id)->orderBy('created_at', 'desc')->get();
        //with(['user' => function ($q) {  $q->select('id', 'name');  }])->
        $patient->makeVisible('created_at');
        $patient = $patient->keyBy('id');
        $patient = $patient->all();
        return response()->json(['list' => array_values($patient)], 201);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        // if(!$request->user()->hasRole('SUPER_ADMIN'))
        //      return response()->json(['message'=>'You are not authorized for this request'],HttpFoundationResponse::HTTP_NOT_ACCEPTABLE);

        //  return    response()->json([
        //     'success' => true,
        //    // 'Message' => 'User '.$user->name.' Registered Successfully',
        //     'myRequest' => $request->all(),
        //     //'image' => $request->file('image')->getClientOriginalName(),

        // ], HttpFoundationResponse::HTTP_CREATED);

        $validator = $this->validator($request->all());



        if ($validator->fails())
            return response()->json([
                'success' => false,
                'Message' => $validator->errors()->first(),
                'message' => $validator->errors()->first(),
                'error' => $validator->errors(),
                'errors' => $validator->errors(),
            ], HttpFoundationResponse::HTTP_NOT_ACCEPTABLE);
        // return response()->json([
        //     'success' => true, 'data'=>$data->all()],200);

        $myPatient = $this->create($request); //only('name','phone','email', 'password','active','whatsapp','image')


        if ($myPatient)
            return response()->json([
                'success' => true,
                'Message' => 'Patient ' . $myPatient->display_name . ' (' . $myPatient->code . ') Registered Successfully',
                'patient' => $myPatient,

            ], HttpFoundationResponse::HTTP_CREATED);

        return response()->json([
            'success' => false,
            'Message' => 'General Error',
        ], HttpFoundationResponse::HTTP_CREATED);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        //
        // return response()->json(['message'=>'User Not valid'],HttpFoundationResponse::HTTP_NOT_ACCEPTABLE);
        $myPatient = Patient::with(['user' => function ($q) {
            $q->select('id', 'name')->with('doctorProfile:id,user_id,code');
        }])->find($id);
        // $doctors = $myUser->doctors;
        // $user=User::find($id);
        if (!$myPatient) {
            return response()->json(['message' => 'Patient Not valid'], HttpFoundationResponse::HTTP_NOT_ACCEPTABLE);
        }
        if ($this->doctorDenied($myPatient)) {
            return response()->json(['success' => false, 'message' => 'You are not authorized to access this patient.'], 403);
        }
        $myPatient->makeVisible(['dob']);
        // if(!Auth::user()->hasRole('SUPER_ADMIN'))
        //     return response()->json(['message'=>'You are not authorized for this request'],HttpFoundationResponse::HTTP_NOT_ACCEPTABLE);

        return response()->json(['patient' => $myPatient, 'message' => 'My Roles Successfuly Collected', "success" => true], HttpFoundationResponse::HTTP_ACCEPTED);
        // return response()->json(["roles" => $myUser->getRoleNames(), 'message' => 'My Roles Successfuly Collected', "success" => true],HttpFoundationResponse::HTTP_ACCEPTED);

    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $patient = Patient::find($id);
        if (!$patient) {
            return response()->json([
                'success' => false,
                'id' => $id,
                'Message' => 'Patient Not Vailable',
            ], HttpFoundationResponse::HTTP_NOT_FOUND);
        }
        if ($this->doctorDenied($patient)) {
            return response()->json(['success' => false, 'Message' => 'You are not authorized to access this patient.', 'message' => 'You are not authorized to access this patient.'], 403);
        }

        $validator = Validator::make($request->all(), [
            'name_ar' => array_merge(['sometimes'], self::arabicNameRules()),
            'name_en' => ['sometimes', 'nullable', 'string', 'max:255'],
        ], self::nameMessages());
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'Message' => $validator->errors()->first(),
                'message' => $validator->errors()->first(),
                'error' => $validator->errors(),
                'errors' => $validator->errors(),
            ], HttpFoundationResponse::HTTP_NOT_ACCEPTABLE);
        }

        try {
            $data = $request->all();
            if (array_key_exists('age', $data)) {
                // the form posts everything as text: "", "null" or "42"
                $data['age'] = is_numeric($data['age']) ? (int) $data['age'] : null;
            }
            $patient->update($data);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'id' => $id,
                'Message' => $e,
                'request' => $request->all()
            ], HttpFoundationResponse::HTTP_NOT_ACCEPTABLE);
        }
        if ($patient) {
            return response()->json([
                'success' => true,
                'Message' => 'Patient ' . $patient->display_name . ' Updated Successfully',
                'patient' => $patient,
            ], HttpFoundationResponse::HTTP_CREATED);
        }

        return response()->json([
            'success' => false,
            'Message' => 'General Error',
        ], HttpFoundationResponse::HTTP_NOT_ACCEPTABLE);
    }

    /**
     * True when the current user is a DOCTOR (and not an admin) who does not own the patient.
     */
    protected function doctorDenied(Patient $patient)
    {
        $user = Auth::user();
        if (!$user || $user->hasRole(['SUPER_ADMIN', 'DEVELOPER', 'ADMIN']) || !$user->hasRole('DOCTOR')) {
            return false;
        }
        return !PatientDocumentController::canAccess($user, $patient);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        //
        $result = Patient::find($id);
        if (!$result) {
            return response()->json(['success' => false, 'message' => 'Patient not found.'], HttpFoundationResponse::HTTP_NOT_FOUND);
        }

        $result->delete();
    }
    /**
     * permanently Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function force_destroy($id)
    {
        //
        $result = Patient::find($id);

        $result->forceDelete();

        // You may also use the forceDelete method when building Eloquent relationship queries:

        //     $flight->history()->forceDelete();
    }
    /**
     * permanently Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function restore($id)
    {
        //
        $result = Patient::find($id);

        $result->resote();
    }

    /**
     * Create a new user instance after a valid registration.
     *
     * @param  \Illuminate\Http\Request  $request
     *
     * @return \App\Models\Patient
     */
    protected function create(Request $request)
    {

        return Patient::create([
            'name_en' => $request->name_en,
            'name_ar' => trim($request->name_ar),
            'email' => $request->email,
            'telephone' => $request['phone'],
            'dob' => $request->dob,
            'age' => is_numeric($request->age) ? (int) $request->age : null,
            'gender' => $request['gender'],
            'whatsapp' => $request['whatsapp'],
            'refered_by' => Auth::user()->id

        ]);
        return response()->json(['Message' => 'Patient Added Successfully'], HttpFoundationResponse::HTTP_CREATED);
    }

    /**
     * Get a validator for an incoming registration request.
     *
     * @param  array  $data
     * @return \Illuminate\Contracts\Validation\Validator
     */
    protected function validator(array $data)
    {
        return Validator::make($data, [
            'name_ar' => self::arabicNameRules(),
            'name_en' => ['nullable', 'string', 'max:255'],
            'email' => ['string', 'email', 'max:255', 'unique:patients'],
            'phone' => ['required', 'string'],
            // 'photo'=>'image|null|max:1999'
        ], self::nameMessages());
    }

    /** The Arabic name is the patient's official name: required, and really written in Arabic. */
    public static function arabicNameRules(): array
    {
        return ['required', 'string', 'max:255', 'regex:' . \App\Support\PatientName::ARABIC];
    }

    private static function nameMessages(): array
    {
        return [
            'name_ar.required' => 'The Arabic name is required. الاسم بالعربية مطلوب',
            'name_ar.regex' => 'Write the Arabic name in Arabic letters. اكتب الاسم بحروف عربية',
        ];
    }
}
