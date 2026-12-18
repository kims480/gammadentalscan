<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ScanResults;
use App\Sync\ClinicFiles;
use Illuminate\Http\Request;

/** What the screens need for the clinic file toggle. */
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
            'target' => config('sync.files.target'),
        ]);
    }

    public function setDefault(Request $request)
    {
        $this->staff($request);
        ClinicFiles::setPushDefault($request->boolean('push'));
        return response()->json(['success' => true, 'push_default' => ClinicFiles::pushDefault()]);
    }

    /** The slide toggle on one file. Turning it off stops a waiting push; a file already online stays online. */
    public function toggle(Request $request, $id)
    {
        $this->staff($request);
        abort_unless(ClinicFiles::isClinic(), 404);
        $row = ScanResults::whereNotNull('clinic_key')->findOrFail($id);
        $on = $request->boolean('push');
        $row->forceFill(['push_to_cloud' => $on ? 1 : 0, 'push_error' => null])->save();
        return response()->json(['success' => true, 'push_to_cloud' => (bool) $row->push_to_cloud, 'pushed_at' => $row->pushed_at]);
    }
}
