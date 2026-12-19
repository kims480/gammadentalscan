<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DicomInstance;
use App\Models\ScanRequests;
use App\Services\ScanFileStorage;
use App\Support\DicomHeader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;

/**
 * DICOM studies for the OHIF viewer. Files live in S3 or Google Drive; this keeps an index of their
 * DICOM attributes and serves a short-lived, signed "DICOM JSON" manifest that OHIF loads (/ohif/).
 */
class DicomController extends Controller
{
    const STAFF = ['SUPER_ADMIN', 'DEVELOPER', 'ADMIN'];

    private function isStaff(): bool
    {
        return Auth::user()->hasAnyRole(self::STAFF);
    }

    /** Staff see everything; a doctor only the requests they referred. */
    private function canView(int $requestId): bool
    {
        if ($this->isStaff()) return true;
        return Auth::user()->hasRole('DOCTOR')
            && ScanRequests::where('id', $requestId)->where('refered_by', Auth::user()->id)->exists();
    }

    private function driveKey(): ?string
    {
        return config('services.google_drive.api_key') ?: null;
    }

    /** Step 1 for direct uploads (S3, hosting server, clinic file server): signed PUT URLs under <root>/<request number>/DICOM/. */
    public function presign(Request $request)
    {
        abort_unless($this->isStaff(), 403, 'Not allowed.');
        $driver = ScanFileStorage::driver();
        abort_unless($driver !== 'gdrive' && ScanFileStorage::configured($driver), 409, 'Direct upload is not active: Google Drive is the selected storage.');
        $data = $request->validate([
            'request_id' => 'required|integer|exists:scan_requests,id',
            'files' => 'required|array|min:1|max:100',
            'files.*.name' => 'required|string|max:255',
        ]);
        $out = [];
        $taken = [];
        foreach ($data['files'] as $f) {
            $key = ScanFileStorage::newKey((int) $data['request_id'], $f['name'], 'DICOM', $driver, $taken);
            $taken[] = $key;
            $out[] = ['name' => $f['name'], 'key' => $key] + ScanFileStorage::presignPut($driver, $key, 'application/dicom');
        }
        return response()->json(['success' => true, 'storage' => $driver, 'files' => $out]);
    }

    /**
     * Step 2: read each file's DICOM header and index it. items: [{storage:'s3'|'server'|'onprem', key, name} | {storage:'gdrive', file_id, name}]
     * Files that are not DICOM are reported, not stored.
     */
    public function register(Request $request)
    {
        abort_unless($this->isStaff(), 403, 'Not allowed.');
        $data = $request->validate([
            'request_id' => 'required|integer|exists:scan_requests,id',
            'items' => 'required|array|min:1|max:25',
            'items.*.storage' => 'required|in:s3,server,onprem,gdrive',
            'items.*.key' => 'nullable|string|max:500',
            'items.*.file_id' => 'nullable|string|max:100',
            'items.*.name' => 'nullable|string|max:255',
        ]);
        $rid = (int) $data['request_id'];
        $ok = 0; $errors = [];
        foreach ($data['items'] as $it) {
            $name = $it['name'] ?? ($it['key'] ?? $it['file_id'] ?? 'file');
            try {
                $head = $this->readHead($it, $rid);
                $h = DicomHeader::parse($head);
                if ($h === null && strlen($head) >= 524288) { // header may be longer than the first 512 KB
                    $h = DicomHeader::parse($this->readHead($it, $rid, 8388608));
                }
                if ($h === null) { $errors[] = ['name' => $name, 'message' => 'Not a readable DICOM file.']; continue; }
                $meta = array_diff_key($h, ['TransferSyntaxUID' => 1]);
                DicomInstance::updateOrCreate(
                    ['request_id' => $rid, 'sop_uid' => $h['SOPInstanceUID']],
                    [
                        'storage' => $it['storage'],
                        's3_key' => $it['storage'] !== 'gdrive' ? $it['key'] : null,
                        'file_id' => $it['storage'] === 'gdrive' ? $it['file_id'] : null,
                        'file_name' => $it['name'] ?? null,
                        'size' => $it['storage'] !== 'gdrive' ? ScanFileStorage::size($it['storage'], $it['key']) : null,
                        'study_uid' => $h['StudyInstanceUID'],
                        'series_uid' => $h['SeriesInstanceUID'],
                        'instance_number' => $h['InstanceNumber'] ?? null,
                        'series_number' => $h['SeriesNumber'] ?? null,
                        'modality' => $h['Modality'] ?? null,
                        'study_description' => $h['StudyDescription'] ?? null,
                        'series_description' => $h['SeriesDescription'] ?? null,
                        'metadata' => $meta,
                        'uploaded_by' => Auth::user()->id,
                    ]
                );
                $ok++;
            } catch (\Throwable $e) {
                $errors[] = ['name' => $name, 'message' => $e->getMessage()];
            }
        }
        return response()->json(['success' => $ok > 0 || !$errors, 'registered' => $ok, 'errors' => $errors], $ok === 0 && $errors ? 422 : 200);
    }

    private function readHead(array $it, int $rid, int $bytes = 524288): string
    {
        if ($it['storage'] !== 'gdrive') {
            $key = $it['key'] ?? '';
            // only objects under this request's folders
            abort_unless(ScanFileStorage::keyBelongsToRequest($rid, $key), 422, 'Invalid file key.');
            abort_unless(ScanFileStorage::configured($it['storage']), 422, 'That storage is not configured.');
            return ScanFileStorage::readHead($it['storage'], $key, $bytes);
        }
        $apiKey = $this->driveKey();
        abort_unless($apiKey, 422, 'Google Drive API key is not configured (GOOGLE_DRIVE_API_KEY).');
        $id = $it['file_id'] ?? '';
        abort_unless(preg_match('/^[A-Za-z0-9_-]{10,}$/', $id), 422, 'Invalid Drive file id.');
        $r = Http::withHeaders(['Range' => 'bytes=0-' . ($bytes - 1)])->timeout(60)->get("https://www.googleapis.com/drive/v3/files/{$id}", ['alt' => 'media', 'key' => $apiKey]);
        abort_unless($r->successful(), 422, 'Google Drive refused the file (is it shared as "anyone with the link"?).');
        return $r->body();
    }

    /** Studies indexed for a request (doctors: only their own). */
    public function studies(Request $request)
    {
        $rid = (int) $request->query('request_id');
        abort_unless($rid && $this->canView($rid), 403, 'Not allowed.');
        $rows = DicomInstance::where('request_id', $rid)->get(['study_uid', 'series_uid', 'modality', 'study_description', 'series_description', 'size', 'storage', 'created_at']);
        $studies = $rows->groupBy('study_uid')->map(function ($g, $uid) {
            return [
                'study_uid' => $uid,
                'description' => $g->first()->study_description ?: 'DICOM study',
                'modalities' => $g->pluck('modality')->filter()->unique()->values(),
                'series_count' => $g->pluck('series_uid')->unique()->count(),
                'instance_count' => $g->count(),
                'size' => $g->sum('size') ?: null,
                'storage' => $g->first()->storage,
                'uploaded_at' => optional($g->max('created_at'))->toIso8601String(),
            ];
        })->values();
        return response()->json(['success' => true, 'studies' => $studies, 'viewer_installed' => is_file(public_path('ohif/index.html'))]);
    }

    /** A link that opens the study in OHIF: the manifest URL is signed and expires. */
    public function viewerUrl(Request $request)
    {
        $rid = (int) $request->query('request_id');
        $uid = (string) $request->query('study_uid');
        abort_unless($rid && $uid && $this->canView($rid), 403, 'Not allowed.');
        abort_unless(is_file(public_path('ohif/index.html')), 503, 'The DICOM viewer is not installed on this server.');
        abort_unless(DicomInstance::where('request_id', $rid)->where('study_uid', $uid)->exists(), 404, 'Study not found.');
        $manifest = URL::temporarySignedRoute('dicom.manifest', now()->addHours(3), ['requestId' => $rid, 'study' => $uid]);
        return response()->json(['success' => true, 'url' => url('/ohif/viewer/dicomjson') . '?url=' . rawurlencode($manifest)]);
    }

    /** Removes the viewer index of a study (the files themselves are kept). */
    public function destroyStudy(Request $request)
    {
        abort_unless($this->isStaff(), 403, 'Not allowed.');
        $data = $request->validate(['request_id' => 'required|integer', 'study_uid' => 'required|string|max:128']);
        $n = DicomInstance::where('request_id', $data['request_id'])->where('study_uid', $data['study_uid'])->delete();
        return response()->json(['success' => true, 'removed' => $n]);
    }

    /** Public, signed. The DICOM JSON manifest that OHIF's "dicomjson" data source reads. */
    public function manifest(Request $request, $requestId)
    {
        $studyUid = (string) $request->query('study');
        $rows = DicomInstance::where('request_id', $requestId)->where('study_uid', $studyUid)->get();
        abort_if($rows->isEmpty(), 404);
        $apiKey = $this->driveKey();
        $first = $rows->first()->metadata;
        $series = [];
        foreach ($rows->groupBy('series_uid') as $suid => $g) {
            $g = $g->sortBy([['instance_number', 'asc'], ['id', 'asc']]);
            $f = $g->first();
            $instances = [];
            foreach ($g as $row) {
                if ($row->storage !== 'gdrive') {
                    $url = ScanFileStorage::presignGet($row->storage, (string) $row->s3_key, (string) $row->file_name, false, 180);
                } else {
                    $url = $apiKey ? "https://www.googleapis.com/drive/v3/files/{$row->file_id}?alt=media&key={$apiKey}" : null;
                }
                if (!$url) continue;
                $instances[] = ['metadata' => $row->metadata, 'url' => 'dicomweb:' . $url];
            }
            $series[] = [
                'SeriesInstanceUID' => $suid,
                'SeriesNumber' => $f->series_number ?? 1,
                'SeriesDescription' => $f->series_description ?: '',
                'Modality' => $f->modality ?: 'OT',
                'instances' => $instances,
            ];
        }
        return response()->json(['studies' => [[
            'StudyInstanceUID' => $studyUid,
            'StudyDescription' => $first['StudyDescription'] ?? 'DICOM study',
            'StudyDate' => $first['StudyDate'] ?? '',
            'StudyTime' => $first['StudyTime'] ?? '',
            'PatientName' => $first['PatientName'] ?? '',
            'PatientID' => $first['PatientID'] ?? '',
            'AccessionNumber' => $first['AccessionNumber'] ?? '',
            'PatientSex' => $first['PatientSex'] ?? '',
            'NumInstances' => $rows->count(),
            'Modalities' => $rows->pluck('modality')->filter()->unique()->implode('\\'),
            'series' => $series,
        ]]], 200, ['Cache-Control' => 'no-store']);
    }
}
