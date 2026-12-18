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
        $report = (new ChangeApplier(null, 'push'))->apply($changes);
        return response()->json(['success' => true] + $report);
    }

    /** Cloud -> clinic: changes made online since the cursor. */
    public function pull(Request $request)
    {
        $cursor = (int) $request->query('cursor', 0);
        $limit = min(1000, max(1, (int) $request->query('limit', config('sync.batch'))));
        $this->authorizeCall($request, $cursor . '|' . $limit);
        return response()->json((new ChangeExporter())->since($cursor, $limit));
    }

    public function ping(Request $request)
    {
        $this->authorizeCall($request, 'ping');
        return response()->json(['ok' => true, 'time' => now()->toIso8601String()]);
    }
}
