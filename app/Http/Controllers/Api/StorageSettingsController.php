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
        ];
    }

    public function show()
    {
        return response()->json($this->payload());
    }

    public function update(Request $request)
    {
        $data = $request->validate(['driver' => 'required|in:gdrive,s3']);
        if ($data['driver'] === 's3') {
            [$ok, $message] = ScanFileStorage::test();
            if (!$ok) {
                return response()->json(['success' => false, 'message' => 'Cannot switch to S3: ' . $message], 422);
            }
        }
        ScanFileStorage::setDriver($data['driver']);
        $label = $data['driver'] === 's3' ? 'Amazon S3' : 'Google Drive';
        return response()->json($this->payload() + ['message' => 'New uploads will now use ' . $label . '.']);
    }

    public function test()
    {
        [$ok, $message] = ScanFileStorage::test();
        return response()->json(['success' => $ok, 'message' => $message], $ok ? 200 : 422);
    }
}
