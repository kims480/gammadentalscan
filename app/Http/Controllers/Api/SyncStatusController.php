<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ScanResults;
use App\Sync\ClinicFiles;
use App\Sync\SyncClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What the top-bar indicator shows. Cheap on purpose: it is polled every few seconds by every open screen. */
class SyncStatusController extends Controller
{
    private function staff(Request $request): bool
    {
        $u = $request->user();
        return $u && $u->hasAnyRole(['SUPER_ADMIN', 'DEVELOPER', 'ADMIN']);
    }

    public function status(Request $request)
    {
        $out = ['ok' => true, 'enabled' => (bool) config('sync.enabled'), 'role' => config('sync.role'), 'time' => now()->toIso8601String()];
        if (!$out['enabled'] || config('sync.role') !== 'clinic' || !Schema::hasTable('sync_state')) {
            return response()->json($out);
        }
        $state = DB::table('sync_state')->pluck('v', 'k');
        $push = (int) ($state['push_cursor'] ?? 0);
        $syncingSince = $state['syncing_since'] ?? null;
        if ($syncingSince && now()->diffInSeconds($syncingSince) > 900) {
            $syncingSince = null; // a crashed run must not leave "syncing" on forever
        }
        $out += [
            'pending' => (int) DB::table('sync_changes')->where('id', '>', $push)->selectRaw('COUNT(DISTINCT tbl, uuid) AS c')->value('c'),
            'files_waiting' => ScanResults::where('push_to_cloud', 1)->whereNull('pushed_at')->whereNotNull('clinic_key')->count(),
            'cloud_reachable' => ($state['cloud_reachable'] ?? '1') === '1',
            'last_sync_at' => $state['last_sync_at'] ?? null,
            'last_attempt_at' => $state['last_attempt_at'] ?? null,
            'last_error' => $state['last_error'] ?? null,
            'syncing' => (bool) $syncingSince,
            'push_default' => ClinicFiles::pushDefault(),
        ];
        if ($this->staff($request)) {
            $out['conflicts'] = DB::table('sync_conflicts')->count();
        }
        return response()->json($out);
    }

    /** "Sync now" for managers on the clinic PC. */
    public function run(Request $request)
    {
        abort_unless($this->staff($request) && config('sync.enabled') && config('sync.role') === 'clinic', 403);
        \Illuminate\Support\Facades\Artisan::call('sync:run');
        \Illuminate\Support\Facades\Artisan::call('sync:files');
        $status = json_decode($this->status($request)->getContent(), true);
        return response()->json($status + ['ran' => true]);
    }
}
