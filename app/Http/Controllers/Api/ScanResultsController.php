<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ScanCateg;
use App\Models\ScanRequests;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as HttpFoundationResponse;
use App\Models\ScanResults;
use App\Models\ScanStatus;
use App\Models\ScanStaus;
use Dotenv\Result\success;
use Illuminate\Support\Facades\Auth;
use App\Services\ScanFileStorage;

class ScanResultsController extends Controller
{
    // protected $id;
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function __construct()
    {
        # code...
        
        $this->middleware('role:SUPER_ADMIN|DEVELOPER|ADMIN|DOCTOR');
        //$this->auth = $auth;
        // $this->$id = $id;
    }
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $scanFiles = ScanResults::query();
        if (! Auth::user()->hasAnyRole(['SUPER_ADMIN', 'DEVELOPER', 'ADMIN'])) {
            // doctors only see results of the requests they referred
            $scanFiles->whereIn('request_id', \App\Models\ScanRequests::where('refered_by', Auth::user()->id)->pluck('id'));
        }
        $scanFiles = $scanFiles->get();
        return response()->json(['message' => 'Request Dispatched successfully', 'success' => true, 'data' => $scanFiles], HttpFoundationResponse::HTTP_CREATED);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        if (is_array($request->requestFiles) && count($request->requestFiles) == 1) {
            $item = $request->requestFiles[0];
            $scanRequest = ScanResults::firstOrCreate(

                ['file_id' => $item['id']],
                [
                    // 'file_id' => $item['id'],
                    'file_name' => $item['name'],
                    'request_id' => $request->request_id,
                    'file_categ' => $request->file_categ['id'],
                    'folder_id' => $request->folder_id,
                    'file_ext' => pathinfo($item['name'], PATHINFO_EXTENSION),
                    'uploaded_by' => Auth::user()->id,
                    'comment' => $request->comment,
                ]
            );
            if ($scanRequest) {
                $scanStatus = ScanStatus::updateOrCreate(
                    ['Action_id' => 4],
                    [
                        'Action_id' => "Done",
                        'scan_request_id' => $request->request_id,
                        'Action_by' => Auth::user()->id,
                        // 'created_at' => date_format(date_create(), 'U = Y-m-d H:i:s')
                    ]
                );
                $scanStatus->save();
            }
            return response()->json(['message' => 'File Saved successfully', 'success' => true, 'data' => $scanRequest, 'status' => $scanStatus], HttpFoundationResponse::HTTP_CREATED);
        }
        if (is_array($request->requestFiles) && count($request->requestFiles) > 1) {
            foreach ($request->requestFiles as $sFile) {
                $scanRequest = ScanResults::firstOrCreate(
                    ['file_id' => $sFile['id']],
                    [
                        // 'file_id' => json_encode($sFile)['id'],
                        'file_name' => $sFile['name'],
                        'request_id' => $request->request_id,
                        'file_categ' => $request->file_categ['id'],
                        'folder_id' => $request->folder_id,
                        'file_ext' => pathinfo($sFile['name'], PATHINFO_EXTENSION),
                        'uploaded_by' => Auth::user()->id,
                        'comment' => $request->comment,
                    ]
                );
            }
            if ($scanRequest) {
                $permission = [
                    [
                        'Action_id' => 3, //insert has no acces for mutators //create Model::create -- has access to mutator 'Action_id' => 'On-Process',
                        'scan_request_id' => $request->request_id,
                        'Action_by' => Auth::user()->id,
                        'created_at' => date("Y-m-d H:i:s"),
                        'updated_at' => date("Y-m-d H:i:s")
                    ],
                    [
                        'Action_id' => 4,
                        'scan_request_id' => $request->request_id,
                        'Action_by' => Auth::user()->id,
                        'created_at' => date("Y-m-d H:i:s"),
                        'updated_at' => date("Y-m-d H:i:s")
                    ]
                ];
                $scanStatus = ScanStatus::insert($permission);
                // $scanStatus->save();
            }
            return response()->json(['message' => 'Files Saved successfully', 'success' => true, 'data' => $scanRequest, 'status' => $scanStatus], HttpFoundationResponse::HTTP_CREATED);
        }

        return response()->json(['message' => 'Error Saving files', 'success' => false, 'data' => $request->requestFiles], HttpFoundationResponse::HTTP_NOT_ACCEPTABLE);
    }


    /**
     * S3 step 1: hand the browser a short-lived presigned PUT URL per file (the bucket stays private).
     */
    public function s3Presign(Request $request)
    {
        $this->authorizeUpload();
        $data = $request->validate([
            'request_id' => 'required|integer|exists:scan_requests,id',
            'files' => 'required|array|min:1|max:50',
            'files.*.name' => 'required|string|max:255',
            'files.*.type' => 'nullable|string|max:150',
        ]);
        $out = [];
        foreach ($data['files'] as $f) {
            $key = ScanFileStorage::newKey((int) $data['request_id'], $f['name']);
            $type = $f['type'] ?? null;
            $out[] = ['name' => $f['name'], 'key' => $key, 'content_type' => $type ?: 'application/octet-stream', 'url' => ScanFileStorage::presignPut($key, $type)];
        }
        return response()->json(['success' => true, 'files' => $out]);
    }

    /**
     * S3 step 2: after the browser uploaded the files, link them to the request.
     */
    public function s3Save(Request $request)
    {
        $this->authorizeUpload();
        $data = $request->validate([
            'request_id' => 'required|integer|exists:scan_requests,id',
            'file_categ' => 'required',
            'comment' => 'nullable|string|max:100',
            'files' => 'required|array|min:1|max:50',
            'files.*.key' => 'required|string|max:500',
            'files.*.name' => 'required|string|max:255',
        ]);
        $categ = is_array($data['file_categ']) ? ($data['file_categ']['id'] ?? null) : $data['file_categ'];
        $prefix = 'scan-results/' . (int) $data['request_id'] . '/';
        $saved = [];
        foreach ($data['files'] as $f) {
            // only keys this request's presign could have issued, and only objects that really arrived
            if (strpos($f['key'], $prefix) !== 0 || strpos($f['key'], '..') !== false || !ScanFileStorage::exists($f['key'])) {
                return response()->json(['success' => false, 'message' => 'File "' . $f['name'] . '" was not found in storage. Upload it again.'], 422);
            }
            $saved[] = ScanResults::firstOrCreate(['file_id' => 's3:' . substr(md5($f['key']), 0, 20)], [
                'storage' => 's3',
                's3_key' => $f['key'],
                'size' => ScanFileStorage::size($f['key']),
                'file_name' => substr($f['name'], 0, 60),
                'request_id' => $data['request_id'],
                'file_categ' => $categ,
                'file_ext' => substr(pathinfo($f['name'], PATHINFO_EXTENSION), 0, 10),
                'uploaded_by' => Auth::user()->id,
                'comment' => $data['comment'] ?? null,
            ]);
        }
        $now = date('Y-m-d H:i:s');
        ScanStatus::insert([
            ['Action_id' => 3, 'scan_request_id' => $data['request_id'], 'Action_by' => Auth::user()->id, 'created_at' => $now, 'updated_at' => $now],
            ['Action_id' => 4, 'scan_request_id' => $data['request_id'], 'Action_by' => Auth::user()->id, 'created_at' => $now, 'updated_at' => $now],
        ]);
        return response()->json(['success' => true, 'message' => count($saved) . ' file(s) saved to this request.', 'data' => $saved], HttpFoundationResponse::HTTP_CREATED);
    }

    private function authorizeUpload()
    {
        // doctors may view results; only staff upload
        abort_unless(Auth::user()->hasAnyRole(['SUPER_ADMIN', 'DEVELOPER', 'ADMIN']), 403, 'Not allowed.');
        abort_unless(ScanFileStorage::driver() === 's3' && ScanFileStorage::s3Configured(), 409, 'Amazon S3 storage is not active.');
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $scanResult = ScanRequests::select('id', 'rq_num')
            ->with(['scan_results' => function ($q) {
                $q->with(['scanCateg' => function ($r) {
                    $r->select('id', 'categ_name', 'points');
                }]);
            }])->where('id', $id)
            ->orWhere('rq_num', $id)->get();
        // $scanResult = ScanResults::with(['scan_request' => function ($q, $myId = $this->id) {
        //     $q->select('id', 'rqNum')->where('id', $myId)->orWhere('rq_num', $myId);
        // }, 'scanCategs' => function ($q) {
        //     $q->select('id', 'scan_name', 'points');
        // }])->where('request_id', $id)
        //     ->get();
        // $scanResults = collect($scanResults);
        // $scanFiles = $scanResults->transform(function ($value, $key) {
        //     return  [
        //         'files' => $value['scan_results'],

        //     ];
        // });
        // $scanfiles = $scanResult->scan_results();
        return response()->json(['message' => 'Case Files Collected', 'success' => true, 'files' => $scanResult[0]->scan_results], HttpFoundationResponse::HTTP_ACCEPTED);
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
        $result = ScanResults::find($id);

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
        $result = ScanResults::find($id);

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
        $result = ScanResults::find($id);

        $result->resote();
    }
}
