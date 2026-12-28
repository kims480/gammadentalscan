<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\PatientDocument;
use App\Models\ScanRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class PatientDocumentController extends Controller
{
    const DISK = 'local';

    /**
     * Single authorization point.
     * SUPER_ADMIN / DEVELOPER / ADMIN: any patient. DOCTOR: own patients only. Others: none.
     */
    public static function canAccess($user, Patient $patient)
    {
        if (!$user) {
            return false;
        }
        if ($user->hasRole(['SUPER_ADMIN', 'DEVELOPER', 'ADMIN'])) {
            return true;
        }
        if ($user->hasRole('DOCTOR')) {
            return (int) $patient->getRawOriginal('refered_by') === (int) $user->id;
        }
        return false;
    }

    protected function deny()
    {
        return response()->json(['success' => false, 'message' => 'You are not authorized to access this patient.'], 403);
    }

    protected function notFound()
    {
        return response()->json(['success' => false, 'message' => 'Patient not found.'], 404);
    }

    protected function loadPatient($id)
    {
        return Patient::find($id); // soft-deleted patients are excluded
    }

    public function profile(Request $request, $id)
    {
        $patient = $this->loadPatient($id);
        if (!$patient) return $this->notFound();
        if (!self::canAccess($request->user(), $patient)) return $this->deny();

        $patient->makeVisible(['dob', 'created_at']);
        $documents = $patient->documents()->with('uploader')->orderBy('created_at', 'desc')->orderBy('id', 'desc')->get();
        $documents->each->makeVisible(['created_at']);

        $requests = ScanRequests::where('patient_id', $patient->id)->orderBy('created_at', 'desc')->get()
            ->map(function ($r) {
                return [
                    'id' => $r->id,
                    'rq_num' => $r->rq_num,
                    'status' => $r->status,
                    'created_at' => optional($r->created_at)->toDateTimeString(),
                    'purpose' => $r->purpose,
                ];
            });

        $referrer = $patient->user ? ['id' => $patient->user->id, 'code' => optional($patient->user->doctorProfile)->code, 'name' => $patient->user->name] : null;
        $photoDoc = $documents->firstWhere('type', 'photo');
        $data = $patient->toArray();
        $data['refered_by'] = $patient->getRawOriginal('refered_by');
        $data['referrer'] = $referrer;
        $data['address'] = $patient->getRawOriginal('address');
        $data['photo_document_id'] = $photoDoc ? $photoDoc->id : null;
        $data['created_at'] = optional($patient->created_at)->toDateTimeString();

        return response()->json([
            'success' => true,
            'patient' => $data,
            'documents' => $documents->values(),
            'requests' => $requests,
            'counts' => ['documents' => $documents->count(), 'requests' => $requests->count()],
        ]);
    }

    public function index(Request $request, $id)
    {
        $patient = $this->loadPatient($id);
        if (!$patient) return $this->notFound();
        if (!self::canAccess($request->user(), $patient)) return $this->deny();

        $documents = $patient->documents()->with('uploader')->orderBy('created_at', 'desc')->orderBy('id', 'desc')->get();
        $documents->each->makeVisible(['created_at']);
        return response()->json(['success' => true, 'documents' => $documents]);
    }

    public function store(Request $request, $id)
    {
        $patient = $this->loadPatient($id);
        if (!$patient) return $this->notFound();
        if (!self::canAccess($request->user(), $patient)) return $this->deny();

        $validator = Validator::make($request->all(), [
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
            'type' => ['required', 'in:' . implode(',', PatientDocument::TYPES)],
            'title' => ['nullable', 'string', 'max:255'],
        ]);
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $file = $request->file('file');
        if ($request->input('type') === 'photo' && strpos((string) $file->getMimeType(), 'image/') !== 0) {
            return response()->json(['success' => false, 'message' => 'A photo must be an image file.'], 422);
        }

        $path = $file->store('patient-documents/' . $patient->id, self::DISK);

        $doc = PatientDocument::create([
            'patient_id' => $patient->id,
            'type' => $request->input('type'),
            'title' => $request->input('title'),
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime' => $file->getMimeType(),
            'size' => $file->getSize(),
            'uploaded_by' => $request->user()->id,
        ]);

        if ($doc->type === 'photo') {
            $patient->photo = $path;
            $patient->save();
        }

        $doc->load('uploader');
        $doc->makeVisible(['created_at']);
        return response()->json(['success' => true, 'message' => 'Document uploaded', 'document' => $doc], 201);
    }

    public function destroy(Request $request, $id)
    {
        $doc = PatientDocument::find($id);
        if (!$doc) return response()->json(['success' => false, 'message' => 'Document not found.'], 404);
        $patient = Patient::find($doc->patient_id);
        if (!$patient) return $this->notFound();
        if (!self::canAccess($request->user(), $patient)) return $this->deny();

        $wasPhoto = $doc->type === 'photo';
        $doc->delete(); // soft delete; file kept on disk

        if ($wasPhoto) {
            $latest = $patient->documents()->where('type', 'photo')->orderBy('created_at', 'desc')->orderBy('id', 'desc')->first();
            $patient->photo = $latest ? $latest->file_path : null;
            $patient->save();
        }

        return response()->json(['success' => true, 'message' => 'Document deleted']);
    }

    public function file(Request $request, $id)
    {
        $doc = PatientDocument::find($id);
        if (!$doc) return response()->json(['success' => false, 'message' => 'Document not found.'], 404);
        $patient = Patient::find($doc->patient_id);
        if (!$patient) return $this->notFound();
        if (!self::canAccess($request->user(), $patient)) return $this->deny();

        $disk = Storage::disk(self::DISK);
        if (!$disk->exists($doc->file_path)) {
            return response()->json(['success' => false, 'message' => 'File not found.'], 404);
        }

        $headers = ['Content-Type' => $doc->mime, 'X-Content-Type-Options' => 'nosniff'];
        $name = $doc->original_name ?: ('document-' . $doc->id);
        if ($request->query('download')) {
            return $disk->download($doc->file_path, $name, $headers);
        }
        return $disk->response($doc->file_path, $name, $headers, 'inline');
    }
}
