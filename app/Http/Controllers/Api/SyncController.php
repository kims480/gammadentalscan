<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Sync\ChangeApplier;
use App\Sync\ChangeExporter;
use App\Sync\Signature;
use Illuminate\Http\Request;

/** Cloud side of the offline sync. Machine-to-machine: signed with the shared secret, no user session. */
class SyncController extends Controller
{
    private function authorizeCall(Request $request, string $payload)
    {
        if (!config('sync.enabled') || config('sync.role') !== 'cloud') {
            abort(404);
        }
        if (!Signature::valid((string) config('sync.secret'), $request->header('X-Sync-Time'), $request->header('X-Sync-Signature'), $payload)) {
            abort(401, 'Bad signature');
        }
    }

    /** Clinic -> cloud: apply the clinic's changes (they overwrite the online copy). */
    public function push(Request $request)
    {
        $this->authorizeCall($request, $request->getContent());
        $changes = (array) $request->input('changes', []);
        $branch = \App\Sync\BranchScope::idForCode(\Illuminate\Support\Facades\DB::connection(), $request->header('X-Sync-Branch'));
        $report = (new ChangeApplier(null, 'push', $branch))->apply($changes);
        return response()->json(['success' => true] + $report);
    }

    /** Cloud -> clinic: changes made online since the cursor. */
    public function pull(Request $request)
    {
        $cursor = (int) $request->query('cursor', 0);
        $limit = min(1000, max(1, (int) $request->query('limit', config('sync.batch'))));
        $this->authorizeCall($request, $cursor . '|' . $limit);
        $branch = \App\Sync\BranchScope::idForCode(\Illuminate\Support\Facades\DB::connection(), $request->header('X-Sync-Branch'));
        return response()->json((new ChangeExporter())->since($cursor, $limit, $branch));
    }

    /** Clinic asks for the PNT-/DCTR- IDs of people it already has. */
    public function codes(Request $request)
    {
        $this->authorizeCall($request, $request->getContent());
        $data = $request->validate(['table' => 'required|in:patients,doctors', 'uuids' => 'required|array|max:500', 'uuids.*' => 'string|max:36']);
        return response()->json(['success' => true, 'codes' => \Illuminate\Support\Facades\DB::table($data['table'])
            ->whereIn('uuid', $data['uuids'])->whereNotNull('code')->pluck('code', 'uuid')]);
    }

    public function ping(Request $request)
    {
        $this->authorizeCall($request, 'ping');
        return response()->json(['ok' => true, 'time' => now()->toIso8601String()]);
    }

    /** Clinic asks where to upload a file that was synced earlier (cloud picks its configured object storage). */
    public function filePresign(Request $request)
    {
        $this->authorizeCall($request, $request->getContent());
        $row = \App\Models\ScanResults::where('uuid', (string) $request->input('uuid'))->first();
        if (!$row) {
            return response()->json(['success' => false, 'message' => 'The file record has not reached the online server yet.', 'retry' => true], 409);
        }
        // the clinic may ask for a specific online storage; without it the online server's own setting decides (old behaviour)
        $want = (string) $request->input('storage');
        if ($want !== '' && !in_array($want, ['s3', 'server'], true)) {
            return response()->json(['success' => false, 'message' => 'Unknown online storage.'], 422);
        }
        if ($want !== '' && !\App\Services\ScanFileStorage::configured($want)) {
            return response()->json(['success' => false, 'message' => 'The online server has no ' . \App\Services\ScanFileStorage::LABELS[$want] . ' set up (AWS keys and bucket in its .env).'], 409);
        }
        $driver = $want !== '' ? $want : \App\Services\ScanFileStorage::driver();
        if ($driver === 'gdrive' || !\App\Services\ScanFileStorage::configured($driver)) {
            return response()->json(['success' => false, 'message' => 'The online storage is Google Drive (or not configured): set SYNC_FILES_TARGET=gdrive on the clinic PC, or choose S3 / hosting server online.'], 409);
        }
        $key = \App\Services\ScanFileStorage::newKey((int) $row->request_id, (string) ($request->input('name') ?: $row->file_name), '', $driver);
        return response()->json(['success' => true, 'storage' => $driver, 'key' => $key] + \App\Services\ScanFileStorage::presignPut($driver, $key, $request->input('type')));
    }

    /** Which online storages a clinic may copy files to (the clinic screens only offer these). */
    public function fileDestinations(Request $request)
    {
        $this->authorizeCall($request, $request->getContent());
        return response()->json([
            'success' => true,
            's3' => \App\Services\ScanFileStorage::s3Configured(),
            'server' => true,
            'driver' => \App\Services\ScanFileStorage::driver(),
        ]);
    }

    /** Clinic reports the upload finished: the online row now points at the online copy. */
    public function fileComplete(Request $request)
    {
        $this->authorizeCall($request, $request->getContent());
        $row = \App\Models\ScanResults::where('uuid', (string) $request->input('uuid'))->first();
        if (!$row) {
            return response()->json(['success' => false, 'message' => 'Unknown file.'], 404);
        }
        $storage = (string) $request->input('storage');
        if ($storage === 'gdrive') {
            $fileId = (string) $request->input('file_id');
            if ($fileId === '') {
                return response()->json(['success' => false, 'message' => 'file_id is required.'], 422);
            }
            $row->update(['storage' => 'gdrive', 'file_id' => $fileId, 'folder_id' => mb_substr((string) $request->input('folder_id'), 0, 60), 's3_key' => null]);
        } else {
            $key = (string) $request->input('key');
            if (!in_array($storage, ['s3', 'server', 'onprem'], true) || !\App\Services\ScanFileStorage::keyBelongsToRequest((int) $row->request_id, $key) || !\App\Services\ScanFileStorage::exists($storage, $key)) {
                return response()->json(['success' => false, 'message' => 'The file did not arrive in online storage.'], 422);
            }
            $row->update(['storage' => $storage, 's3_key' => $key, 'size' => \App\Services\ScanFileStorage::size($storage, $key)]);
        }
        return response()->json(['success' => true]);
    }
}
