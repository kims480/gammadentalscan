<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\RequestNote;
use App\Models\ScanRequests;
use App\Models\ScanResults;
use App\Models\ScanStatus;
use App\Models\User;
use App\Support\PatientName;
use App\Support\PublicCode;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response as HttpFoundationResponse;


class ScanRequestsController extends Controller
{
    public function __construct()
    {
        // the plain USER role must not create requests
        $this->middleware('role:SUPER_ADMIN|DEVELOPER|ADMIN|DOCTOR')->only(['dispatchRequest', 'store']);
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        //
        // $scanRequest = ScanRequests::get();
        if ($request->user()->hasRole('SUPER_ADMIN') || $request->user()->hasRole('DEVELOPER') || $request->user()->hasRole('ADMIN')) {
            $scanRequest = ScanRequests::with(['user' => function ($q) {
                $q->select('id', 'name')->with('doctorProfile:id,user_id');
            }, 'patient' => function ($q) {
                $q->select('id', 'name_ar', 'name_en');
            }])->orderBy('id', 'desc')->get();
        } elseif ($request->user()->hasRole('DOCTOR')) {
            $scanRequest = ScanRequests::with(['user' => function ($q) {
                $q->select('id', 'name')->with('doctorProfile:id,user_id');
            }, 'patient' => function ($q) {
                $q->select('id', 'name_ar', 'name_en');
            }])->where('refered_by', Auth::user()->id)->orderBy('id', 'desc')->get();
        } else {
            return response()->json([
                'success' => false,
                'message' => 'You are not authorized to access'
            ], HttpFoundationResponse::HTTP_FORBIDDEN);
        }

        // $scanRequest = ScanRequests::with(['user', 'patient'])->orderBy('id', 'desc')->get();
        $scanRequest = $scanRequest->makeVisible(['created_at', 'updated_at']);
        $scanRequest = collect($scanRequest);
        $requestList = $scanRequest->transform(function ($value, $key) {
            return  [
                'id' => $value['id'],
                'patient' => $value['patient_name'],
                'doctor' => $value['doctor_name'],
                'status' =>  $value['status'],
                'rqNum' => $value['rq_num'],
                // 'purposesFinal'=>$value['purpose'],
                // 'getOtherPurpose'=>$value['scan_name'],
                // 'twoDImaging'=>$value['two_d_imaging'],
                // 'ThreeDPrinting'=>$value['three_d_printing'],
                // 'threeDImaging'=>$value['three_d_imaging'],
                // 'Photography'=>$value['photography'],
                // 'requiredPhoto'=>$value['report_type'],
                'created_at' => $value['created_at'],
                'updated_at' => $value['updated_at'],
            ];
        });
        return response()->json(
            [
                'requests' => $requestList->all(),
                'success' => true,
                //  'patient_name'=>$scanRequest['patient']->name_en
                //  'kk'=>$scanRequest
                'message' => 'Requests Collected Sucessfully'
            ],
            HttpFoundationResponse::HTTP_ACCEPTED
        );
    }
    /**
     * Display a single item of list of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function scanRequest(Request $request, $id)
    {
        //
        // $scanRequest = ScanRequests::get();
        $viewColumns = [
            'id', 'rq_num', 'status', 'created_at', 'updated_at', 'patient_id', 'refered_by', 'scan_name', 'branch_id',
            'purpose', 'two_d_imaging', 'three_d_imaging', 'photography', 'three_d_printing', 'report_type'
        ];
        $relations = [
            'user' => function ($q) {
                $q->select('id', 'name', 'email', 'phone', 'deleted_at')->with('doctorProfile:id,user_id');
            },
            'patient' => function ($q) {
                $q->select('id', 'name_en', 'name_ar', 'telephone', 'whatsapp', 'email');
            }
        ];
        if ($request->user()->hasRole('SUPER_ADMIN') || $request->user()->hasRole('DEVELOPER') || $request->user()->hasRole('ADMIN')) {

            $scanRequests = ScanRequests::select($viewColumns)->where(function ($q) use ($id) {
                $q->where('id', $id)->orWhere('rq_num', $id);
            })->with($relations)->orderBy('id', 'desc')->get();
        } elseif ($request->user()->hasRole('DOCTOR') && !($request->user()->hasRole('SUPER_ADMIN') || $request->user()->hasRole('DEVELOPER'))) {
            // a doctor only ever sees the requests he referred
            $scanRequests = ScanRequests::select($viewColumns)
                ->where('refered_by', Auth::user()->id)
                ->where(function ($q) use ($id) {
                    $q->where('id', $id)->orWhere('rq_num', $id);
                })->with($relations)->orderBy('id', 'desc')->get();
        } else {
            return response()->json([
                'success' => false,
                'message' => 'You are not authorized to access'
                //  'patient_name'=>$scanRequest['patient']->name_en
                //  'kk'=>$scanRequest

            ], HttpFoundationResponse::HTTP_FORBIDDEN);
        }
        $scanRequests = $scanRequests->makeVisible(['created_at', 'updated_at']);
        // a deleted account: the doctor's name stays on the request, their contact details do not
        foreach ($scanRequests as $r) if ($r->user && $r->user->trashed()) $r->user->forceFill(['email' => null, 'phone' => null]);
        $scanRequest = collect($scanRequests);
        $requestList = $scanRequest->transform(function ($value, $key) {
            return  [
                'id' => $value['id'],
                'rqNum' => $value['rq_num'],
                'branch_id' => $value['branch_id'],
                'patient' => $value['patient_name'],
                'doctor' => $value['doctor_name'] ? $value['doctor_name'] : json_decode("{'id':" . Auth::user()->id . ",'name':" . Auth::user()->name . "'}"),
                'status' =>  $value['status'],
                // 'purposesFinal'=>$value['purpose'],
                // 'getOtherPurpose'=>$value['scan_name'],
                // 'twoDImaging'=>$value['two_d_imaging'],
                // 'ThreeDPrinting'=>$value['three_d_printing'],
                // 'threeDImaging'=>$value['three_d_imaging'],
                // 'Photography'=>$value['photography'],
                // 'requiredPhoto'=>$value['report_type'],
                'created_at' => $value['created_at'],
                'updated_at' => $value['updated_at'],
                // ---- added for the redesigned request view (additions only) ----
                'purposesFinal' => $value['purpose'],
                'getOtherPurpose' => $value['scan_name'],
                'twoDImaging' => $value['two_d_imaging'],
                'ThreeDPrinting' => $value['three_d_printing'],
                'threeDImaging' => $value['three_d_imaging'],
                'Photography' => $value['photography'],
                'requiredPhoto' => $value['report_type'],
                'patient_details' => $value->patient ? [
                    'id' => $value->patient->id,
                    'code' => $value->patient->code,
                    'display_name' => $value->patient->display_name,
                    'name_en' => $value->patient->name_en,
                    'name_ar' => $value->patient->name_ar,
                    'phone' => $value->patient->telephone ?: $value->patient->whatsapp,
                    'email' => $value->patient->email,
                ] : null,
                'doctor_details' => $value->user ? [
                    'id' => $value->user->id,
                    'code' => optional($value->user->doctorProfile)->code,
                    'name' => $value->user->name,
                    'phone' => $value->user->phone,
                    'email' => $value->user->email,
                ] : null,
                // the notes everyone on this request may read (staff-only notes stay in the extras)
                'notes' => $this->requestNotes($value),
                'history' => $this->requestHistory($value),
                'results' => $this->requestResults($value['id']),
            ];
        });
        $viewer = $request->user();
        return response()->json(
            [
                'data' => $requestList->all(),
                'extra' => $scanRequests,
                'success' => true,
                'viewer' => [
                    'id' => $viewer->id,
                    'name' => $viewer->name,
                    'roles' => $viewer->getRoleNames()->values(),
                ],
                //  'patient_name'=>$scanRequest['patient']->name_en
                //  'kk'=>$scanRequest
                'message' => 'Requests Collected Sucessfully'
            ],
            HttpFoundationResponse::HTTP_ACCEPTED
        );
    }

    private function requestNotes($scanRequest)
    {
        $made = \Carbon\Carbon::parse($scanRequest['created_at']);
        return RequestNote::where('scan_request_id', $scanRequest['id'])->where('is_internal', false)
            ->with('author:id,name')->orderBy('created_at')->orderBy('id')->get()
            ->map(function ($n) use ($made) {
                // written on the request form itself, not added afterwards
                $withRequest = (int) $n->status_id === 1 && $n->created_at && abs($made->diffInSeconds($n->created_at)) <= 5;
                return ['id' => $n->id, 'body' => $n->body, 'with_request' => $withRequest, 'by' => optional($n->author)->name, 'at' => optional($n->created_at)->toIso8601String()];
            })->values();
    }

    /**
     * Status history of a request (read only), oldest first: [{id, text, by, at}].
     * The initial "Dispatched" step is not stored in scan_status, so it is
     * derived from the request itself.
     */
    private function requestHistory($scanRequest)
    {
        $texts = [1 => 'Dispatched', 2 => 'Accepted', 3 => 'On-Process', 4 => 'Done', 5 => 'Delivered', 9 => 'Rejected', 10 => 'Canceled'];
        $rows = ScanStatus::where('scan_request_id', $scanRequest['id'])
            ->with(['user' => function ($q) {
                $q->select('id', 'name');
            }])->get();

        $history = [];
        foreach ($rows as $row) {
            $actionId = (int) $row->getRawOriginal('Action_id');
            if (!isset($texts[$actionId])) {
                continue;
            }
            $at = $row->getRawOriginal('updated_at') ?: $row->getRawOriginal('created_at');
            $history[] = [
                'id' => $actionId,
                'text' => $texts[$actionId],
                'by' => $row->user ? $row->user->name : null,
                'at' => $at ? \Carbon\Carbon::parse($at)->toIso8601String() : null,
            ];
        }
        $hasDispatched = false;
        foreach ($history as $h) {
            if ($h['id'] === 1) {
                $hasDispatched = true;
            }
        }
        if (!$hasDispatched) {
            $created = $scanRequest->getRawOriginal('created_at');
            array_unshift($history, [
                'id' => 1,
                'text' => 'Dispatched',
                'by' => $scanRequest->user ? $scanRequest->user->name : null,
                'at' => $created ? \Carbon\Carbon::parse($created)->toIso8601String() : null,
            ]);
        }
        usort($history, function ($a, $b) {
            return strcmp((string) $a['at'], (string) $b['at']);
        });
        return $history;
    }

    /**
     * Result files uploaded for a request (read only).
     */
    /** local_only | waiting | failed | pushed (on the clinic PC), at_clinic (online, file not pushed yet), or null */
    private function clinicState($r)
    {
        if (!config('sync.enabled')) {
            return null;
        }
        if ($r->clinic_key && \App\Sync\ClinicFiles::isClinic()) {
            if ($r->pushed_at) {
                return 'pushed';
            }
            return !$r->push_to_cloud ? 'local_only' : ($r->push_error && strpos($r->push_error, 'Waiting') !== 0 ? 'failed' : 'waiting');
        }
        return $r->storage === 'clinic' ? 'at_clinic' : null;
    }

    /** The newest copy-to-cloud job of each file (else its upload job), with live progress, for the file list chips. */
    private function transfersOf($requestId, array $storages = []): array
    {
        // transfer details are for staff; doctors only see their result files
        $u = \App\Branches\BranchContext::user();
        if (!$u || !$u->hasAnyRole(['SUPER_ADMIN', 'DEVELOPER', 'ADMIN', 'RADIOLOGIST'])) return [[], []];
        if (!\Illuminate\Support\Facades\Schema::hasTable('upload_jobs')) return [[], []];
        \App\Services\UploadJobs::reapStale();
        $jobs = \App\Models\UploadJob::withoutGlobalScopes()->where('scan_request_id', $requestId)->whereNotNull('scan_result_id')->orderBy('id')->get();
        $beats = \App\Services\UploadJobs::beats($jobs->pluck('id')->all());
        $out = [];
        $copies = [];
        $keep = array_flip(['id', 'kind', 'destination', 'status', 'percent', 'last_error', 'attempts', 'origin', 'this_server']);
        foreach ($jobs as $j) {
            $v = \App\Services\UploadJobs::view($j, $beats[$j->id] ?? null);
            if (\App\Services\UploadJobs::isCopy($j, $storages[$j->scan_result_id] ?? '')) {
                // a "Copy to Google Drive" of this file: shown on its own, the newest one wins
                $copies[$j->scan_result_id] = array_intersect_key($v, $keep);
                continue;
            }
            $cur = $out[$j->scan_result_id] ?? null;
            // a push job outranks the browser upload that created the file
            if (!$cur || $j->kind === 'push' || $cur['kind'] !== 'push') {
                $out[$j->scan_result_id] = array_intersect_key($v, $keep);
            }
        }
        return [$out, $copies];
    }

    /**
     * Where a file is stored, in the order a person reads it: the place it was saved to first, then every other place that
     * holds it (the clinic PC's own copy, copies made on Google Drive). Plain labels, no internal paths.
     */
    private function locationsOf($r, array $copies, bool $clinicHolds): array
    {
        $names = ['gdrive' => 'Google Drive', 'server' => 'Hosting server', 's3' => 'Amazon S3', 'onprem' => 'On-premises server', 'clinic' => 'Clinic file server'];
        $storage = $r->storage ?: 'gdrive';
        $out = [['type' => $storage, 'label' => $names[$storage] ?? $storage, 'primary' => true, 'copy' => false, 'id' => null, 'link' => $storage === 'gdrive' ? 'https://drive.google.com/file/d/' . $r->file_id . '/view' : null]];
        if ($clinicHolds && $storage !== 'clinic') {
            $out[] = ['type' => 'clinic', 'label' => $names['clinic'], 'primary' => false, 'copy' => false, 'id' => null, 'link' => null];
        }
        foreach ($copies as $c) {
            $out[] = ['type' => $c['storage'], 'label' => $c['label'], 'primary' => false, 'copy' => true, 'id' => $c['id'], 'link' => $c['link']];
        }
        return $out;
    }

    private function requestResults($requestId)
    {
        $storages = ScanResults::withTrashed()->where('request_id', $requestId)->pluck('storage', 'id')->all();
        [$transfers, $copyJobs] = $this->transfersOf($requestId, $storages);
        $copyRows = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('file_copies')) {
            foreach (\App\Models\FileCopy::whereIn('scan_result_id', array_keys($storages))->orderBy('id')->get() as $c) {
                $copyRows[$c->scan_result_id][] = $c->view();
            }
        }
        $folder = \App\Services\ScanFileStorage::requestFolder((int) $requestId);
        return ScanResults::where('request_id', $requestId)
            ->with([
                'scanCateg' => function ($q) {
                    $q->select('id', 'categ_name');
                },
                'users' => function ($q) {
                    $q->select('id', 'name');
                },
            ])->orderBy('id', 'desc')->get()->map(function ($r) use ($transfers, $copyJobs, $copyRows, $folder) {
                $copies = $copyRows[$r->id] ?? [];
                $clinicHolds = (bool) ($r->clinic_key && \App\Sync\ClinicFiles::isClinic());
                $storage = $r->storage ?: 'gdrive';
                $download = $r->download_link;
                return [
                    'id' => $r->id,
                    'file_id' => $r->file_id,
                    'file_name' => $r->file_name,
                    'file_ext' => $r->file_ext,
                    'category' => $r->scanCateg ? $r->scanCateg->categ_name : null,
                    'uploaded_by' => $r->users ? $r->users->name : null,
                    'comment' => $r->comment,
                    'uploaded_at' => $r->created_at ? $r->created_at->toIso8601String() : null,
                    'storage' => $r->storage ?: 'gdrive',
                    'size' => $r->size,
                    'drive_link' => $r->storage && $r->storage !== 'gdrive' ? $r->view_link : 'https://drive.google.com/file/d/' . $r->file_id . '/view',
                    'view_link' => $r->view_link,
                    'download_link' => $r->download_link,
                    // Ph3: where the file is relative to the clinic (null when offline mode is not used)
                    'clinic_state' => $this->clinicState($r),
                    'push_to_cloud' => (bool) $r->push_to_cloud,
                    'push_error' => $r->push_error,
                    'push_target' => $r->push_target,
                    'transfer' => $transfers[$r->id] ?? null,
                    // where the file is kept (badges) and the extra copies made from the browser
                    'locations' => $this->locationsOf($r, $copies, $clinicHolds),
                    'folder_path' => $folder,
                    'copies' => $copies,
                    'copy_job' => $copyJobs[$r->id] ?? null,
                    // this browser can read the stored file from this server's addresses: the Copy to Google Drive button
                    'can_copy_to_drive' => $storage !== 'gdrive' && !array_filter($copies, function ($c) {
                        return $c['storage'] === 'gdrive';
                    }) && ($clinicHolds || ($storage !== 'clinic' && $r->s3_key && $download)),
                ];
            })->values();
    }
    /**
     * Display a single item of list of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function updateRequestStatus(Request $request, $id)
    {
        //
        // $scanRequest = ScanRequests::get();
        if ($request->user()->hasRole('SUPER_ADMIN') || $request->user()->hasRole('DEVELOPER') || $request->user()->hasRole('ADMIN')) {

            $scanRequests = ScanRequests::findOrFail($id);
            $scanRequests->status =  $request['status'];
            $scanRequests->save();
        } elseif ($request->user()->hasRole('DOCTOR') && $request['status'] === 'Canceled') {
            $scanRequests = ScanRequests::findOrFail($id);
            $scanRequests->status =  $request['status'];
            $scanRequests->save();
        } else {
            return response()->json([
                'success' => false,
                'message' => 'You are not authorized to access'
                //  'patient_name'=>$scanRequest['patient']->name_en
                //  'kk'=>$scanRequest

            ], HttpFoundationResponse::HTTP_FORBIDDEN);
        }
        $actions = $request['status'] ?
            (
                ($request['status'] === 'Canceled') ? 10
                : (
                    ($request['status'] === 'Dispatched') ? 1
                    : (
                        ($request['status'] === 'Accepted') ? 2
                        : (
                            ($request['status'] === 'Processing') ? 3
                            : (
                                ($request['status'] === 'Done') ? 4
                                : (
                                    ($request['status'] === 'Delivered') ? 3
                                    : (
                                        ($request['status'] === 'Rejected') ? 9 : 0))))))) : 0;

        $scanStatus = ScanStatus::updateOrCreate(
            ['scan_request_id' => $id, 'Action_id' => $actions],
            [
                'Action_id' => $request['status'],
                'scan_request_id' => $id,
                // 'scan_request_id' => $request->request_id,
                'Action_by' => Auth::user()->id,
                'updated_at' => date("Y-m-d H:i:s")
            ]
        );
        $scanStatus->save();

        \App\Services\ScanRequestNotifier::statusChanged($scanRequests, $request->user());
        if (in_array($request['status'], ['Done', 'Delivered'], true)) {
            \App\Services\Loyalty::completed($scanRequests);
        }

        return response()->json(
            [

                [
                    'id' => $scanRequests->id,
                    'rqNum' => $scanRequests->rq_num,
                    'patient' => $scanRequests->patient_name,
                    'status' => $scanRequests->status
                ],
                'status' => $scanStatus,
                'success' => true,
                //  'patient_name'=>$scanRequest['patient']->name_en
                //  'kk'=>$scanRequest
                'message' => 'Request (' . PatientName::withRequest($scanRequests->rq_num, optional($scanRequests->patient)->display_name) . ') status is ' . $request['status'] . ' now.'
            ],
            HttpFoundationResponse::HTTP_ACCEPTED
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show(Request $request, $id)
    {
        if ($request->user()->hasRole('SUPER_ADMIN') || $request->user()->hasRole('DEVELOPER') || $request->user()->hasRole('ADMIN')) {
            $scanRequest = ScanRequests::whereId($id)->with([
                'user' => function ($q) {
                    $q->select('id', 'name')->with('doctorProfile:id,user_id');
                },
                'patient' => function ($q) {
                    $q->select('id', 'name_en', 'name_ar');
                }
            ])->orderBy('id', 'desc')->get();
        } elseif ($request->user()->hasRole('DOCTOR')) {

            $scanRequest = ScanRequests::where('id', $id)->where('refered_by', Auth::user()->id)->with([
                'patient' => function ($q) {
                    $q->select('id', 'name_en', 'name_ar');
                }
            ])->orderBy('id', 'desc')->get();
        } else {
            return response()->json([
                'success' => false,
                'message' => 'You are not authorized to access'

                //  'patient_name'=>$scanRequest['patient']->name_en
                //  'kk'=>$scanRequest

            ], HttpFoundationResponse::HTTP_FORBIDDEN);
        }
        $scanRequest = $scanRequest->makeVisible(['created_at', 'updated_at']);
        $scanRequest = collect($scanRequest);
        $requestList = $scanRequest->transform(function ($value, $key) {
            return  [
                'id' => $value['id'],
                'rqNum' => $value['rq_num'],
                'patient' => $value['patient_name'],
                'doctor' => $value['doctor_name'],
                'status' =>  $value['status'],
                'purposesFinal' => $value['purpose'],
                'getOtherPurpose' => $value['scan_name'],
                'twoDImaging' => $value['two_d_imaging'],
                'ThreeDPrinting' => $value['three_d_printing'],
                'threeDImaging' => $value['three_d_imaging'],
                'Photography' => $value['photography'],
                'requiredPhoto' => $value['report_type'],
                'created_at' => $value['created_at'],
                'updated_at' => $value['updated_at'],
            ];
        });
        return response()->json([
            'request' => $scanRequest,
            'message' => 'Request Collected Sucessfully',
            'success' => true,
            //  'patient_name'=>$scanRequest['patient']->name_en
            //  'kk'=>$scanRequest

        ], HttpFoundationResponse::HTTP_ACCEPTED);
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
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        //\
        $result = ScanRequests::find($id);

        $result->delete();

        //ScanResults::destroy(1); //it can delete the record directly instead of calling then delete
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
        $result = ScanRequests::find($id);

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
        $result = ScanRequests::find($id);

        $result->resote();
    }
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function getPatientList(Request $request)
    {
        //
        $patient = '';
        if ($request->user()->hasRole('SUPER_ADMIN') || $request->user()->hasRole('DEVELOPER') || $request->user()->hasRole('ADMIN')) {
            $patient = Patient::select('id', 'name_en', 'name_ar')->get();
        } elseif ($request->user()->hasRole('DOCTOR')) {
            $patient = Patient::select('id', 'name_en', 'name_ar')->where('refered_by', Auth::user()->id)->get();
        } else {
            return response()->json([
                'success' => false,
                'message' => 'You are not authorized to access'
                //  'patient_name'=>$scanRequest['patient']->name_en
                //  'kk'=>$scanRequest

            ], HttpFoundationResponse::HTTP_FORBIDDEN);
        }
        $patientList = $patient->toBase()->map(function ($value, $key) {
            return $this->pickerRow($value);
        });
        $patient = $patient->keyBy('id');
        $patient = $patient->all();
        return response()->json(['list' => $patientList, 'patients' => array_values($patient)], 201);
    }
    /** One patient of a picker: `name` is what people read and search, Arabic first. */
    private function pickerRow(Patient $p): array
    {
        return ['id' => $p->id, 'code' => $p->code, 'name' => $p->label(), 'name_ar' => $p->name_ar, 'name_en' => $p->name_en];
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function getDoctorsPatientsList(Request $request)
    {
        //
        $doctorList = '';
        $patientList = '';
        if ($request->user()->hasRole('SUPER_ADMIN') || $request->user()->hasRole('DEVELOPER') || $request->user()->hasRole('ADMIN')) {
            $patient = Patient::select('id', 'name_en', 'name_ar')->get();
            $doctor = User::role('DOCTOR')->select('users.id', 'users.name', 'users.phone')->orderBy('users.name')->get();
            $doctor->load('doctorProfile');
            $doctorList = $doctor->toBase()->map(function ($value) {
                $profile = $value->doctorProfile ?: PublicCode::ensureDoctor($value);
                // phone lets the New Request picker search by number too; notes are shown to staff once the doctor is picked
                return ['id' => $value['id'], 'code' => $profile->code, 'name' => $value['name'], 'name_ar' => $profile->name_ar, 'phone' => $value['phone'], 'notes' => $profile->notes];
            });
        } elseif ($request->user()->hasRole('DOCTOR')) {
            $patient = Patient::select('id', 'name_en', 'name_ar')->where('refered_by', Auth::user()->id)->get();
        } else {
            return response()->json([
                'success' => false,
                'message' => 'You are not authorized to access'
            ], HttpFoundationResponse::HTTP_FORBIDDEN);
        }
        $patientList = $patient->toBase()->map(function ($value, $key) {
            return $this->pickerRow($value);
        });
        // $patient = $patient->keyBy('id');
        // $patient = $patient->all();

        return response()->json(['patients' => $patientList, 'doctors' => $doctorList], 201);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function dispatchRequest(Request $request)
    {
        $patientId = data_get($request->patient, 'id');
        if (! $patientId) {
            return response()->json([
                'success' => false,
                'message' => 'Please select a patient before dispatching the request'
            ], HttpFoundationResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        // the ID itself (PNT-...); a number from before the change is nobody
        if (!is_string($patientId) || !Patient::whereKey($patientId)->exists()) {
            return response()->json(['success' => false, 'message' => 'That patient was not found. Please choose the patient again.'], HttpFoundationResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        // The branch that will do the scan: chosen on the form, else the staff member's own, else the main branch.
        $branchId = (int) $request->input('branch_id') ?: null;
        if ($branchId && !\App\Models\Branch::where('active', true)->whereKey($branchId)->exists()) {
            return response()->json(['success' => false, 'message' => 'That branch is not available.'], HttpFoundationResponse::HTTP_UNPROCESSABLE_ENTITY);
        }
        $notes = trim((string) $request->input('notes'));
        if (mb_strlen($notes) > 5000) {
            return response()->json(['success' => false, 'message' => "The doctor's notes are too long (5000 characters at most)."], HttpFoundationResponse::HTTP_UNPROCESSABLE_ENTITY);
        }
        $scanRequest = new ScanRequests([
            // return    response()->json([
            'refered_by' => $request->doctor ? intval($request->doctor['id']) : Auth::user()->id,
            'patient_id' => $patientId,
            'purpose' => $request->purposesFinal,
            'two_d_imaging' => $request->twoDImaging,
            'three_d_printing' => $request->ThreeDPrinting,
            'three_d_imaging' => $request->threeDImaging,
            'photography' => $request->Photography,
            'report_type' => $request->requiredPhoto,
            'scan_name' => $request->getOtherPurpose ? $request->getOtherPurpose : '',
            'status' => "Dispatched",
            'rq_num' => $this->genRq(),
            // only a known method is stored; anything else is ignored rather than failing the request
            'payment_method' => array_key_exists((string) $request->paymentMethod, ScanRequests::PAYMENT_METHODS) ? $request->paymentMethod : null,
        ]);
        if ($branchId) $scanRequest->branch_id = $branchId;
        \Illuminate\Support\Facades\DB::transaction(function () use ($scanRequest, $notes, $request) {
            $scanRequest->save();
            if ($notes !== '') {
                RequestNote::create(['scan_request_id' => $scanRequest->id, 'user_id' => $request->user()->id, 'status_id' => 1, 'body' => $notes, 'is_internal' => false]);
            }
        });
        if ($scanRequest)
            \App\Services\ScanRequestNotifier::newRequest($scanRequest, $request->user());
        // "Calculate price" ticked on the form: freeze the price (always computed here, never taken from the browser)
        if ($scanRequest && $request->boolean('calculatePrice') && \App\Services\Pricing::allowed($request->user())) {
            \App\Services\Pricing::save($scanRequest->fresh(), $request->user());
        }
        if ($scanRequest)
            return response()->json([
                'Message' => 'Request ' . PatientName::withRequest($scanRequest->rq_num, optional($scanRequest->patient)->display_name) . ' Dispatched Successfully',
                'request' => ['id' => $scanRequest->id, 'rq_num' => $scanRequest->rq_num, 'patient' => $scanRequest->patient_name],
            ], HttpFoundationResponse::HTTP_CREATED);

        return response()->json(['Message' => 'Error Creating Request'], HttpFoundationResponse::HTTP_CREATED);
        // if(!$request->user()->hasRole('SUPER_ADMIN'))
        //      return response()->json(['message'=>'You are not authorized for this request'],HttpFoundationResponse::HTTP_NOT_ACCEPTABLE);
        // $patient=$request->patient;
        // foreach(item  )
        //  return    response()->json([
        //     'success' => true,
        //    // 'Message' => 'User '.$user->name.' Registered Successfully',
        //     'myRequest' => $request->all(),
        //     // 'patient' => json_decode($request->patient[0],true),
        //     //'image' => $request->file('image')->getClientOriginalName(),
        //     // 'photo' => $request->file('image')?$request->file('photo')->getClientOriginalName():'NoImage.jpg'
        // ], HttpFoundationResponse::HTTP_CREATED);

        /*
                'scan_name',	'details',	'created_at',	'updated_at',	'refered_by',
                'patient_id',	'purpose',	'two_d_imaging',	'three_d_imaging',
                'photography',	'three_d_printing',	'report_type'
                */
    }
    public function genRq()
    {
        $latest_RQ = ScanRequests::withoutGlobalScopes()->select('id', 'rq_num')->orderBy('id', 'desc')->limit(1)->get();

        if (count($latest_RQ) > 0) {
            $latest_RQ_decoded = json_decode($latest_RQ, true);
            $temp = explode('-', $latest_RQ_decoded[0]['rq_num']);
            date_default_timezone_set('Africa/Cairo');

            if ((int)$temp[1] == (int)date('Ymd')) {
                $rqNum = 'RQ-' . date('Ymd') . '-' . (sprintf('%06d', (int)$temp[2] + 1));
            } else {
                $rqNum = 'RQ-' . date('Ymd') . '-' . (sprintf('%06d', 1));
            }
        } else {
            $rqNum = 'RQ-' . date('Ymd') . '-' . (sprintf('%06d', 1));
        }
        return $rqNum;
    }
}
