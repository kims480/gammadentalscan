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
     * Link files picked from Google Drive to a request (staff only).
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $this->authorizeStaff();
        $files = array_filter((array) $request->requestFiles, function ($f) {
            return is_array($f) && !empty($f['id']) && !empty($f['name']);
        });
        if (!$files || !ScanRequests::whereKey((int) $request->request_id)->exists()) {
            return response()->json(['message' => 'Choose at least one file to save.', 'success' => false], HttpFoundationResponse::HTTP_UNPROCESSABLE_ENTITY);
        }
        $saved = null;
        foreach ($files as $item) {
            $saved = ScanResults::firstOrCreate(
                ['file_id' => $item['id'], 'request_id' => (int) $request->request_id],
                [
                    // the columns are fixed-width: long names would otherwise fail the insert
                    'file_name' => mb_substr($item['name'], 0, 60),
                    'file_categ' => $this->categoryId($request->file_categ),
                    'folder_id' => mb_substr((string) $request->folder_id, 0, 60),
                    'file_ext' => mb_substr(pathinfo($item['name'], PATHINFO_EXTENSION), 0, 10),
                    'uploaded_by' => Auth::user()->id,
                    'comment' => mb_substr((string) $request->comment, 0, 100),
                ]
            );
            if ($saved->wasRecentlyCreated) \App\Services\FileLog::result('file_saved', $saved, 'Linked from Google Drive');
            // the upload monitor knows this Drive file: tie the job to the result row
            \App\Models\UploadJob::where('scan_request_id', (int) $request->request_id)->where('remote_ref', $item['id'])->whereNull('scan_result_id')
                ->get()->each(function ($j) use ($saved) {
                    $j->forceFill(['scan_result_id' => $saved->id])->save();
                });
        }
        $status = $this->markDone((int) $request->request_id);
        $message = count($files) === 1 ? 'File Saved successfully' : 'Files Saved successfully';
        return response()->json(['message' => $message, 'success' => true, 'data' => $saved, 'status' => $status], HttpFoundationResponse::HTTP_CREATED);
    }

    /** The category may arrive as {id, ...}, as an id, or not at all (nothing picked). */
    private function categoryId($categ)
    {
        $id = is_array($categ) ? ($categ['id'] ?? null) : $categ;
        return is_numeric($id) ? (int) $id : null;
    }

    /** One "Done" entry in this request's history. */
    private function markDone(int $requestId)
    {
        return ScanStatus::updateOrCreate(
            ['scan_request_id' => $requestId, 'Action_id' => 4],
            ['Action_id' => 4, 'Action_by' => Auth::user()->id]
        );
    }

    private function authorizeStaff()
    {
        // doctors may view results; only staff add or remove them
        abort_unless(Auth::user()->hasAnyRole(['SUPER_ADMIN', 'DEVELOPER', 'ADMIN']), 403, 'Not allowed.');
    }

    /**
     * Direct upload step 1 (S3, hosting server or clinic file server): a short-lived signed PUT URL per file.
     */
    public function uploadPresign(Request $request)
    {
        $data = $request->validate([
            'request_id' => 'required|integer|exists:scan_requests,id',
            'storage' => 'nullable|in:s3,server,onprem',
            'files' => 'required|array|min:1|max:50',
            'files.*.name' => 'required|string|max:255',
            'files.*.type' => 'nullable|string|max:150',
            // a monitor job lets the browser come back to the same stored file (resume after a pause, a lost connection or a closed tab)
            'job_id' => 'nullable|integer',
            'resume' => 'nullable|boolean',
        ]);
        $driver = $this->authorizeUpload($data['storage'] ?? null);
        $rid = (int) $data['request_id'];
        $job = !empty($data['job_id']) && count($data['files']) === 1
            ? \App\Models\UploadJob::where('kind', 'upload')->where('scan_request_id', $rid)->find($data['job_id'])
            : null;
        $out = [];
        $taken = [];
        foreach ($data['files'] as $f) {
            $type = $f['type'] ?? null;
            // only the key this job was given earlier, and only one this request's presign could have issued
            $again = $job && $request->boolean('resume') && $job->remote_ref && ScanFileStorage::keyBelongsToRequest($rid, $job->remote_ref);
            $key = $again ? $job->remote_ref : ScanFileStorage::newKey($rid, $f['name'], '', $driver, $taken);
            $taken[] = $key;
            if ($job && $job->remote_ref !== $key) {
                $job->forceFill(['remote_ref' => $key])->save();
            }
            $out[] = ['name' => $f['name'], 'key' => $key, 'content_type' => $type ?: 'application/octet-stream', 'resumed' => (bool) $again] + ScanFileStorage::presignPut($driver, $key, $type);
        }
        return response()->json(['success' => true, 'storage' => $driver, 'files' => $out]);
    }

    /**
     * Direct upload step 2: after the browser uploaded the files, link them to the request.
     */
    public function uploadSave(Request $request)
    {
        $this->authorizeUpload($request->input('storage'));
        $data = $request->validate([
            'request_id' => 'required|integer|exists:scan_requests,id',
            'file_categ' => 'nullable',
            'storage' => 'required|in:s3,server,onprem',
            'comment' => 'nullable|string|max:100',
            'files' => 'required|array|min:1|max:50',
            'files.*.key' => 'required|string|max:500',
            'files.*.name' => 'required|string|max:255',
            'files.*.job_id' => 'nullable|integer',
            'push_target' => 'nullable|in:none,gdrive,s3,server',
        ]);
        $categ = $this->categoryId($data['file_categ'] ?? null);
        $saved = [];
        foreach ($data['files'] as $f) {
            // only keys this request's presign could have issued, and only objects that really arrived
            if (!ScanFileStorage::keyBelongsToRequest((int) $data['request_id'], $f['key']) || !ScanFileStorage::exists($data['storage'], $f['key'])) {
                return response()->json(['success' => false, 'message' => 'File "' . $f['name'] . '" was not found in storage. Upload it again.'], 422);
            }
            $attrs = [
                'storage' => $data['storage'],
                's3_key' => $f['key'],
                'size' => ScanFileStorage::size($data['storage'], $f['key']),
                'file_name' => substr($f['name'], 0, 60),
                'request_id' => $data['request_id'],
                'file_categ' => $categ,
                'file_ext' => substr(pathinfo($f['name'], PATHINFO_EXTENSION), 0, 10),
                'uploaded_by' => Auth::user()->id,
                'comment' => $data['comment'] ?? null,
            ];
            if ($data['storage'] === 'server' && \App\Sync\ClinicFiles::isClinic()) {
                // Ph3: on the clinic PC the file stays on its own server; the toggle decides if it also goes online
                $attrs = \App\Sync\ClinicFiles::mark($attrs, $f['key'], $request->has('push_to_cloud') ? $request->boolean('push_to_cloud') : null, $data['push_target'] ?? null);
            }
            $row = ScanResults::firstOrCreate(['file_id' => 'f:' . substr(md5($f['key']), 0, 20)], $attrs);
            $saved[] = $row;
            $this->finishJob($row, $f['job_id'] ?? null, $data['storage'], $f['key']);
        }
        $this->markDone((int) $data['request_id']);
        return response()->json(['success' => true, 'message' => count($saved) . ' file(s) saved to this request.', 'data' => $saved], HttpFoundationResponse::HTTP_CREATED);
    }

    /**
     * The browser reported this file as uploaded: finish its upload job and, on a clinic PC, queue the copy to the cloud.
     */
    private function finishJob(ScanResults $row, $jobId, string $storage, string $key): void
    {
        $job = $jobId ? \App\Models\UploadJob::where('kind', 'upload')->where('scan_request_id', $row->request_id)->find($jobId) : null;
        if (!$job) {
            // an older page without the monitor: still leave a record of the transfer
            $job = \App\Services\UploadJobs::create([
                'scan_request_id' => $row->request_id, 'branch_id' => \App\Models\ScanRequests::whereKey($row->request_id)->value('branch_id'),
                'file_name' => $row->file_name, 'size' => $row->size, 'kind' => 'upload', 'status' => 'uploading',
                'destination' => \App\Sync\ClinicFiles::isClinic() ? 'clinic' : $storage,
            ]);
        }
        if ($job->isActive() || $job->status === 'failed') {
            \App\Services\UploadJobs::complete($job, ['scan_result_id' => $row->id, 'remote_ref' => $key, 'size' => $row->size ?: $job->size]);
        }
        if (\App\Sync\ClinicFiles::isClinic() && $row->clinic_key && !$row->pushed_at) {
            $target = \App\Sync\ClinicFiles::targetFor($row);
            if ($target) {
                $push = \App\Services\UploadJobs::pushJob($row, $target);
                if (!\App\Sync\ClinicFiles::cloudReachable() && $push->status === 'queued') {
                    \App\Services\UploadJobs::waitForNetwork($push, 'Waiting for the internet.');
                }
            }
        }
    }

    /** The storage this upload goes to: the one the page asked for (when this server offers it), else the global setting. */
    private function authorizeUpload(?string $storage = null): string
    {
        $this->authorizeStaff();
        $driver = \App\Sync\ClinicFiles::isClinic() ? 'server' : ($storage ?: ScanFileStorage::driver());
        abort_unless($driver !== 'gdrive' && ScanFileStorage::configured($driver), 409, $storage ? 'That storage is not set up on this server.' : 'Direct upload is not active: Google Drive is the selected storage.');
        return $driver;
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
        $this->authorizeStaff();
        //\
        $result = ScanResults::find($id);

        $result->delete();
        \App\Services\FileLog::result('file_deleted', $result, 'Removed from the request (the stored file is kept)');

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
        $this->authorizeStaff();
        //
        $result = ScanResults::find($id);

        $result->forceDelete();
        \App\Services\FileLog::result('file_purged', $result, 'Record deleted for good');

        // You may also use the forceDelete method when building Eloquent relationship queries:

        //     $flight->history()->forceDelete();
    }
    /**
     * Delete a result file. Without "permanent" it only leaves the request (the stored file is kept, like the Remove button).
     * With "permanent" the file is erased from the storage device it lives on and the record is deleted for good.
     * Google Drive files are erased by the browser (Drive needs the person's own sign-in); then the record goes.
     */
    public function deleteFile(Request $request, $id)
    {
        $this->authorizeStaff();
        $data = $request->validate(['permanent' => 'nullable|boolean', 'drive_deleted' => 'nullable|boolean']);
        $row = ScanResults::withTrashed()->findOrFail($id);
        // only results of requests this person may see (the request model carries the branch scope)
        abort_unless(ScanRequests::whereKey($row->request_id)->exists(), 404, 'File not found.');

        if (empty($data['permanent'])) {
            if (!$row->trashed()) {
                $row->delete();
                \App\Services\FileLog::result('file_deleted', $row, 'Removed from the request (the stored file is kept)');
            }
            return response()->json(['success' => true, 'message' => 'File removed from the request. The stored file is kept.', 'storage_deleted' => false, 'purged' => false]);
        }

        $driver = $row->storage ?: 'gdrive';
        $label = \App\Services\ScanFileStorage::LABELS[$driver] ?? $driver;
        $storageDeleted = false;
        if (in_array($driver, \App\Services\ScanFileStorage::OBJECT_DRIVERS, true)) {
            if ($row->s3_key) {
                $r = \App\Services\ScanFileStorage::delete($driver, $row->s3_key);
                if (!$r['ok']) {
                    \App\Services\FileLog::result('file_delete_failed', $row, 'Not deleted from ' . $label . ': ' . $r['message']);
                    return response()->json(['success' => false, 'message' => $r['message'] . ' Nothing was deleted from the system; try again.'], 502);
                }
                $storageDeleted = true;
            }
        } elseif (empty($data['drive_deleted'])) {
            // Google Drive: the browser has to erase the file first (the server has no Drive access of its own)
            return response()->json(['success' => false, 'message' => 'A Google Drive file is deleted from the browser, signed in to Google Drive.'], 409);
        } else {
            $storageDeleted = true;
        }
        \App\Models\FileCopy::where('scan_result_id', $row->id)->delete(); // the copies on other storages are kept, only their records go
        $row->forceDelete();
        \App\Services\FileLog::result('file_purged', $row, $storageDeleted ? 'Deleted for good from ' . $label . ' and from the system' : 'Record deleted for good (no stored file was recorded)');
        return response()->json(['success' => true, 'message' => $storageDeleted ? 'File deleted from ' . $label . ' for good.' : 'File record deleted.', 'storage_deleted' => $storageDeleted, 'purged' => true]);
    }

    /** Where the browser can read this file from right now: [driver, key] or null (Google Drive, or only at a clinic). */
    private function readableFrom(ScanResults $row): ?array
    {
        if ($row->clinic_key && \App\Sync\ClinicFiles::isClinic()) return ['server', (string) $row->clinic_key];
        $driver = $row->storage ?: 'gdrive';
        if ($driver === 'gdrive' || $driver === 'clinic' || !$row->s3_key) return null;
        return [$driver, (string) $row->s3_key];
    }

    /**
     * A fresh, signed address the browser can read the stored file from (with Range requests), plus its size.
     * "Copy to Google Drive" asks again whenever the address it holds has expired.
     */
    public function source($id)
    {
        $row = ScanResults::findOrFail($id);
        abort_unless(ScanRequests::whereKey($row->request_id)->exists(), 404, 'File not found.');
        $from = $this->readableFrom($row);
        if (!$from) {
            return response()->json(['success' => false, 'message' => ($row->storage === 'clinic' ? 'This file is only on the clinic file server. Open the request from the branch PC address to copy it.' : 'This file is already on Google Drive.')], 422);
        }
        [$driver, $key] = $from;
        $size = $row->size ? (int) $row->size : ScanFileStorage::size($driver, $key);
        if ($size === null) {
            return response()->json(['success' => false, 'message' => 'The file was not found on its storage.'], 404);
        }
        $url = ScanFileStorage::presignGet($driver, $key, (string) $row->file_name, true, 60);
        if (!$url) {
            return response()->json(['success' => false, 'message' => 'This storage is not set up on this server.'], 422);
        }
        return response()->json(['success' => true, 'url' => $url, 'size' => $size, 'name' => $row->file_name, 'storage' => $driver]);
    }

    /** Record a copy of a result file that the browser made on another storage (Google Drive). */
    public function addCopy(Request $request, $id)
    {
        $this->authorizeStaff();
        $data = $request->validate([
            'storage' => 'required|in:gdrive',
            'file_id' => 'required|string|max:255',
            'folder_id' => 'nullable|string|max:255',
            'size' => 'nullable|integer|min:0',
        ]);
        $row = ScanResults::findOrFail($id);
        abort_unless(ScanRequests::whereKey($row->request_id)->exists(), 404, 'File not found.');
        if (($row->storage ?: 'gdrive') === $data['storage']) {
            return response()->json(['success' => false, 'message' => 'The file is already stored there.'], 422);
        }
        $dup = \App\Models\FileCopy::where('scan_result_id', $row->id)->where('storage', $data['storage'])->first();
        if ($dup) {
            return response()->json(['success' => false, 'message' => 'This file already has a copy on Google Drive.', 'copy' => $dup->view()], 409);
        }
        $copy = \App\Models\FileCopy::create([
            'scan_result_id' => $row->id,
            'storage' => $data['storage'],
            'file_id' => $data['file_id'],
            'folder_id' => $data['folder_id'] ?? null,
            'size' => $data['size'] ?? $row->size,
            'created_by' => Auth::id(),
        ]);
        \App\Services\FileLog::result('file_copied', $row, 'Copied to Google Drive (the original stays where it is)');
        return response()->json(['success' => true, 'copy' => $copy->view()], 201);
    }

    public function restore($id)
    {
        $this->authorizeStaff();
        $result = ScanResults::onlyTrashed()->findOrFail($id);
        abort_unless(ScanRequests::whereKey($result->request_id)->exists(), 404, 'File not found.');
        $result->restore();
        \App\Services\FileLog::result('file_restored', $result, 'Put back on the request');
    }
}
