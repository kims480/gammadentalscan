<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ScanResults;
use App\Models\UploadJob;
use App\Services\UploadJobs;
use App\Sync\ClinicFiles;
use Illuminate\Http\Request;

/** What the screens need for the clinic "copy to the cloud" choice. */
class ClinicFilesController extends Controller
{
    private function staff(Request $request)
    {
        abort_unless($request->user() && $request->user()->hasAnyRole(['SUPER_ADMIN', 'DEVELOPER', 'ADMIN']), 403);
    }

    public function mode(Request $request)
    {
        return response()->json([
            'enabled' => (bool) config('sync.enabled'),
            'role' => config('sync.role'),
            'clinic' => ClinicFiles::isClinic(),
            'push_default' => ClinicFiles::pushDefault(),
            'default_target' => ClinicFiles::isClinic() ? ClinicFiles::defaultTarget() : null,
            'target' => config('sync.files.target'),
        ]);
    }

    /** The remembered choice for new uploads. Old clients send only push=true|false; new ones send target. */
    public function setDefault(Request $request)
    {
        $this->staff($request);
        $request->validate(['target' => 'nullable|in:none,gdrive,s3,server']);
        if ($request->has('target')) {
            ClinicFiles::setDefaultTarget($request->input('target'));
        } else {
            ClinicFiles::setPushDefault($request->boolean('push'));
        }
        return response()->json(['success' => true, 'push_default' => ClinicFiles::pushDefault(), 'default_target' => ClinicFiles::defaultTarget()]);
    }

    /**
     * The choice on one file. Off stops a waiting copy; on (optionally with a target) queues it; a file already online stays online.
     */
    public function toggle(Request $request, $id)
    {
        $this->staff($request);
        abort_unless(ClinicFiles::isClinic(), 404);
        $request->validate(['target' => 'nullable|in:none,gdrive,s3,server']);
        $row = ScanResults::whereNotNull('clinic_key')->findOrFail($id);
        $target = $request->input('target');
        $on = $target !== null ? $target !== 'none' : $request->boolean('push');
        if ($row->pushed_at) {
            return response()->json(['success' => true, 'push_to_cloud' => (bool) $row->push_to_cloud, 'push_target' => $row->push_target, 'pushed_at' => $row->pushed_at]);
        }
        if ($on) {
            $target = $target && $target !== 'none' ? $target : (ClinicFiles::defaultTarget() ?: ClinicFiles::legacyTarget());
            $row->forceFill(['push_to_cloud' => 1, 'push_target' => $target, 'push_error' => null])->save();
            $job = UploadJobs::pushJob($row, $target);
            if ($job->status === 'failed') UploadJobs::requeue($job);
        } else {
            $row->forceFill(['push_to_cloud' => 0, 'push_target' => null, 'push_error' => null])->save();
            UploadJob::withoutGlobalScopes()->where('scan_result_id', $row->id)->where('kind', 'push')
                ->whereIn('status', array_merge(UploadJob::ACTIVE, ['failed']))->get()->each(function ($j) {
                    UploadJobs::cancel($j);
                });
        }
        return response()->json(['success' => true, 'push_to_cloud' => (bool) $row->push_to_cloud, 'push_target' => $row->push_target, 'pushed_at' => $row->pushed_at]);
    }
}
