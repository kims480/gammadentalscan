<?php

namespace App\Services;

use App\Models\AppSetting;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Where scan result files are kept: Google Drive (browser-side, legacy) or Amazon S3.
 * S3 transfers go straight between the browser and the bucket through short-lived presigned URLs,
 * so large scans never pass through the web server. The bucket stays private.
 */
class ScanFileStorage
{
    const SETTING = 'storage_driver';
    const DRIVERS = ['gdrive', 's3'];

    public static function driver(): string
    {
        try {
            $d = AppSetting::read(self::SETTING, 'gdrive');
        } catch (\Throwable $e) {
            return 'gdrive'; // settings table not migrated yet
        }
        return in_array($d, self::DRIVERS, true) ? $d : 'gdrive';
    }

    public static function setDriver(string $driver): void
    {
        AppSetting::write(self::SETTING, $driver);
    }

    /** True when the S3 credentials, region and bucket are present in the server .env. */
    public static function s3Configured(): bool
    {
        $c = config('filesystems.disks.s3');
        return !empty($c['key']) && !empty($c['secret']) && !empty($c['region']) && !empty($c['bucket']);
    }

    protected static function client()
    {
        return Storage::disk('s3')->getClient();
    }

    protected static function bucket(): string
    {
        return config('filesystems.disks.s3.bucket');
    }

    public static function newKey(int $requestId, string $filename): string
    {
        $safe = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename($filename));
        $safe = trim(substr($safe, -120), '._') ?: 'file';
        return 'scan-results/' . $requestId . '/' . Str::uuid() . '-' . $safe;
    }

    public static function presignPut(string $key, ?string $contentType, int $minutes = 60): string
    {
        $cmd = self::client()->getCommand('PutObject', [
            'Bucket' => self::bucket(),
            'Key' => $key,
            'ContentType' => $contentType ?: 'application/octet-stream',
        ]);
        return (string) self::client()->createPresignedRequest($cmd, '+' . $minutes . ' minutes')->getUri();
    }

    public static function presignGet(string $key, string $name, bool $download, int $minutes = 15): ?string
    {
        if (!self::s3Configured()) return null;
        try {
            $cmd = self::client()->getCommand('GetObject', [
                'Bucket' => self::bucket(),
                'Key' => $key,
                'ResponseContentDisposition' => ($download ? 'attachment' : 'inline') . '; filename="' . addcslashes(Str::ascii($name) ?: 'file', '"\\') . '"',
            ]);
            return (string) self::client()->createPresignedRequest($cmd, '+' . $minutes . ' minutes')->getUri();
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function exists(string $key): bool
    {
        try {
            return Storage::disk('s3')->exists($key);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function size(string $key): ?int
    {
        try {
            return Storage::disk('s3')->size($key);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Writes, reads back and deletes a tiny object; returns [ok, message]. */
    public static function test(): array
    {
        if (!self::s3Configured()) {
            return [false, 'AWS_ACCESS_KEY_ID, AWS_SECRET_ACCESS_KEY, AWS_DEFAULT_REGION and AWS_BUCKET must be set in the server .env.'];
        }
        $key = 'connection-test/' . Str::uuid() . '.txt';
        try {
            $disk = Storage::disk('s3');
            $disk->put($key, 'ok');
            $back = $disk->get($key);
            $disk->delete($key);
            return $back === 'ok'
                ? [true, 'Connected to bucket ' . self::bucket() . ' (' . config('filesystems.disks.s3.region') . ').']
                : [false, 'The test file could not be read back.'];
        } catch (\Throwable $e) {
            return [false, 'S3 error: ' . $e->getMessage()];
        }
    }
}
