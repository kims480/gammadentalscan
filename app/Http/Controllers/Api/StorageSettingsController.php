<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ScanFileStorage;
use Illuminate\Http\Request;

class StorageSettingsController extends Controller
{
    public function __construct()
    {
        $this->middleware('role:SUPER_ADMIN|DEVELOPER|ADMIN');
    }

    protected function payload(): array
    {
        return [
            'success' => true,
            'driver' => ScanFileStorage::driver(),
            's3' => [
                'configured' => ScanFileStorage::s3Configured(),
                'bucket' => config('filesystems.disks.s3.bucket') ?: null,
                'region' => config('filesystems.disks.s3.region') ?: null,
            ],
            'server' => ['configured' => true],
            'onprem' => [
                'configured' => ScanFileStorage::configured('onprem'),
                'url' => config('services.scan_files.onprem_url') ?: null,
            ],
        ];
    }

    public function show()
    {
        return response()->json($this->payload());
    }

    public function update(Request $request)
    {
        $data = $request->validate(['driver' => 'required|in:' . implode(',', ScanFileStorage::DRIVERS)]);
        $label = ScanFileStorage::LABELS[$data['driver']];
        [$ok, $message] = ScanFileStorage::test($data['driver']);
        if (!$ok) {
            return response()->json(['success' => false, 'message' => 'Cannot switch to ' . $label . ': ' . $message], 422);
        }
        ScanFileStorage::setDriver($data['driver']);
        return response()->json($this->payload() + ['message' => 'New uploads will now use ' . $label . '.']);
    }

    public function test(Request $request)
    {
        $data = $request->validate(['driver' => 'required|in:' . implode(',', ScanFileStorage::DRIVERS)]);
        [$ok, $message] = ScanFileStorage::test($data['driver']);
        return response()->json(['success' => $ok, 'message' => $message], $ok ? 200 : 422);
    }
}
