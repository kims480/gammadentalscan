<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Support\FileGateway;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Where scan result files are kept. Google Drive is handled in the browser; the other three are
 * "object" storages the browser talks to directly through short-lived signed URLs:
 *   s3     - a private Amazon S3 bucket
 *   server - a private folder on the hosting server (served by /files-gateway)
 *   onprem - the clinic's own file server running onprem-gateway/
 */
class ScanFileStorage
{
    const SETTING = 'storage_driver';
    const DRIVERS = ['gdrive', 's3', 'server', 'onprem'];
    const OBJECT_DRIVERS = ['s3', 'server', 'onprem'];
    const LABELS = ['gdrive' => 'Google Drive', 's3' => 'Amazon S3', 'server' => 'Hosting server', 'onprem' => 'Clinic file server'];

    public static function driver(): string
    {
        // Ph3: a clinic PC always keeps files on its own file server (works offline); the toggle sends them online later
        if (\App\Sync\ClinicFiles::isClinic()) {
            return 'server';
        }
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

    public static function s3Configured(): bool
    {
        $c = config('filesystems.disks.s3');
        return !empty($c['key']) && !empty($c['secret']) && !empty($c['region']) && !empty($c['bucket']);
    }

    public static function configured(string $driver): bool
    {
        if ($driver === 's3') return self::s3Configured();
        if ($driver === 'onprem') {
            return !empty(config('services.scan_files.onprem_url')) && strlen((string) config('services.scan_files.onprem_secret')) >= 32;
        }
        return true;
    }

    /** The top folder all request folders live in, the same name on every storage (Google Drive uses it too). */
    public static function rootFolder(): string
    {
        $f = trim(preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) config('services.scan_files.folder', 'Gamma-Dental')), '.-_');
        return $f !== '' ? $f : 'Gamma-Dental';
    }

    /** "<root>/<request number>": the one folder holding every file of a request, on every storage. */
    public static function requestFolder(int $requestId): string
    {
        $num = \App\Models\ScanRequests::withoutGlobalScopes()->whereKey($requestId)->value('rq_num');
        $num = trim(preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) $num), '.-_');
        return self::rootFolder() . '/' . ($num !== '' ? $num : 'request-' . $requestId);
    }

    /** Folders of the older layouts, still valid for files stored before the shared layout existed. */
    public static function legacyFolders(int $requestId): array
    {
        return ['scan-results/' . $requestId . '/', 'dicom/' . $requestId . '/'];
    }

    /** True when a stored key sits in this request's own folder (current layout) or in an older layout's folder. */
    public static function keyBelongsToRequest(int $requestId, string $key): bool
    {
        if (strpos($key, '..') !== false || $key === '') return false;
        foreach (array_merge([self::requestFolder($requestId) . '/'], self::legacyFolders($requestId)) as $p) {
            if (strpos($key, $p) === 0) return true;
        }
        return false;
    }

    private static function safeName(string $filename): string
    {
        $safe = preg_replace('/[^A-Za-z0-9._ -]+/', '_', basename(str_replace('\\', '/', $filename)));
        $safe = trim(preg_replace('/ +/', ' ', $safe));
        $safe = trim(mb_substr($safe, -120), '._ ') ?: 'file';
        $safe = str_replace(' ', '_', $safe);
        if (preg_match(FileGateway::BLOCKED, $safe)) $safe .= '.txt';
        return $safe;
    }

    /**
     * A new storage key: <root>/<request number>/<file name>, optionally in a sub folder (DICOM studies).
     * The name is kept as the person knows it; a file with the same name gets "-2", "-3" ... so nothing is overwritten.
     * $taken lists keys already handed out in the same batch (not stored yet).
     */
    public static function newKey(int $requestId, string $filename, string $sub = '', ?string $driver = null, array $taken = []): string
    {
        $dir = self::requestFolder($requestId) . ($sub !== '' ? '/' . trim($sub, '/') : '');
        $safe = self::safeName($filename);
        $dot = strrpos($safe, '.');
        $stem = $dot > 0 ? substr($safe, 0, $dot) : $safe;
        $ext = $dot > 0 ? substr($safe, $dot) : '';
        for ($n = 1; $n < 500; $n++) {
            $key = $dir . '/' . ($n === 1 ? $stem : $stem . '-' . $n) . $ext;
            if (in_array($key, $taken, true)) continue;
            if ($driver && (self::exists($driver, $key) || self::exists($driver, $key . '.part'))) continue;
            // an upload still running owns its name even before the first byte is stored
            if (\App\Models\UploadJob::withoutGlobalScopes()->where('remote_ref', $key)->whereIn('status', \App\Models\UploadJob::ACTIVE)->exists()) continue;
            return $key;
        }
        return $dir . '/' . Str::uuid() . '-' . $safe;
    }

    /** The folder behind the "hosting server" storage (outside the web root). */
    public static function gateway(): FileGateway
    {
        return new FileGateway(config('services.scan_files.root'), self::serverSecret());
    }

    private static function serverSecret(): string
    {
        return hash_hmac('sha256', 'scan-files', (string) config('app.key'));
    }

    private static function gatewayUrl(string $driver, string $method, string $key, int $minutes, string $name = '', bool $download = false): string
    {
        [$base, $secret] = $driver === 'server'
            ? [url('/files-gateway'), self::serverSecret()]
            : [(string) config('services.scan_files.onprem_url'), (string) config('services.scan_files.onprem_secret')];
        return FileGateway::url($base, $secret, $method, $key, $minutes * 60, $name, $download);
    }

    private static function client()
    {
        return Storage::disk('s3')->getClient();
    }

    private static function bucket(): string
    {
        return config('filesystems.disks.s3.bucket');
    }

    /** @return array ['url' => ..., 'chunked' => bool]  chunked uploads append &offset=&total= to the URL */
    public static function presignPut(string $driver, string $key, ?string $contentType, int $minutes = 240): array
    {
        if ($driver !== 's3') return ['url' => self::gatewayUrl($driver, 'PUT', $key, $minutes), 'chunked' => true];
        $cmd = self::client()->getCommand('PutObject', [
            'Bucket' => self::bucket(),
            'Key' => $key,
            'ContentType' => $contentType ?: 'application/octet-stream',
        ]);
        return ['url' => (string) self::client()->createPresignedRequest($cmd, '+' . $minutes . ' minutes')->getUri(), 'chunked' => false];
    }

    public static function presignGet(string $driver, string $key, string $name, bool $download, int $minutes = 15): ?string
    {
        if (!in_array($driver, self::OBJECT_DRIVERS, true) || !self::configured($driver)) return null;
        try {
            $ascii = Str::ascii($name) ?: 'file';
            if ($driver !== 's3') return self::gatewayUrl($driver, 'GET', $key, $minutes, $ascii, $download);
            $cmd = self::client()->getCommand('GetObject', [
                'Bucket' => self::bucket(),
                'Key' => $key,
                'ResponseContentDisposition' => ($download ? 'attachment' : 'inline') . '; filename="' . addcslashes($ascii, '"\\') . '"',
            ]);
            return (string) self::client()->createPresignedRequest($cmd, '+' . $minutes . ' minutes')->getUri();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Size in bytes, or null when the file is not there (or the storage cannot be reached). */
    public static function size(string $driver, string $key): ?int
    {
        try {
            if ($driver === 's3') return Storage::disk('s3')->size($key);
            if (!FileGateway::validKey($key)) return null;
            if ($driver === 'server') {
                $path = self::gateway()->path($key);
                return is_file($path) ? filesize($path) : null;
            }
            $r = Http::timeout(30)->head(self::gatewayUrl($driver, 'GET', $key, 5));
            return $r->successful() ? (int) $r->header('Content-Length') : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function exists(string $driver, string $key): bool
    {
        return self::size($driver, $key) !== null;
    }

    /**
     * Erase a stored file from the storage device itself. Already gone counts as done.
     * @return array ['ok' => bool, 'message' => string]  ok is true only when the file is really not there any more
     */
    /** Move a stored file to another key on the same storage (hosting/clinic server or S3). */
    public static function move(string $driver, string $from, string $to): array
    {
        if (!FileGateway::validKey($from) || !FileGateway::validKey($to)) return ['ok' => false, 'message' => 'The stored file name is not valid.'];
        try {
            if ($driver === 'server') {
                $src = self::gateway()->path($from);
                $dst = self::gateway()->path($to);
                if (!is_file($src)) return ['ok' => false, 'message' => 'The file is not on the storage.'];
                if (file_exists($dst)) return ['ok' => false, 'message' => 'A file with the new name already exists.'];
                if (!is_dir(dirname($dst)) && !@mkdir(dirname($dst), 0775, true) && !is_dir(dirname($dst))) return ['ok' => false, 'message' => 'The folder could not be created (permission problem?).'];
                if (!@rename($src, $dst)) return ['ok' => false, 'message' => 'The file could not be moved (permission problem?).'];
                return ['ok' => true, 'message' => 'Moved.'];
            }
            if ($driver === 's3') {
                $disk = Storage::disk('s3');
                if (!$disk->exists($from)) return ['ok' => false, 'message' => 'The file is not on the storage.'];
                if ($disk->exists($to)) return ['ok' => false, 'message' => 'A file with the new name already exists.'];
                $disk->copy($from, $to);
                if (!$disk->exists($to)) return ['ok' => false, 'message' => 'The copy did not arrive.'];
                $disk->delete($from);
                return ['ok' => true, 'message' => 'Moved.'];
            }
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'The storage refused the move: ' . $e->getMessage()];
        }
        return ['ok' => false, 'message' => 'Moving is not possible on this storage.'];
    }

    public static function delete(string $driver, string $key): array
    {
        if (!in_array($driver, self::OBJECT_DRIVERS, true)) return ['ok' => false, 'message' => 'This storage cannot be deleted from here.'];
        if (!FileGateway::validKey($key)) return ['ok' => false, 'message' => 'The stored file name is not valid.'];
        try {
            if ($driver === 's3') {
                Storage::disk('s3')->delete($key);
            } elseif ($driver === 'server') {
                $path = self::gateway()->path($key);
                if (is_file($path) && !@unlink($path)) return ['ok' => false, 'message' => 'The file could not be removed from the hosting server folder (permission problem?).'];
                if (is_file($path . '.part')) @unlink($path . '.part'); // an unfinished copy of the same upload
            } else {
                $r = Http::timeout(30)->delete(self::gatewayUrl($driver, 'DELETE', $key, 5));
                if (!$r->successful() && $r->status() !== 404) return ['ok' => false, 'message' => 'The file server answered ' . $r->status() . ' and did not delete the file.'];
            }
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Could not reach the storage to delete the file: ' . mb_substr($e->getMessage(), 0, 160)];
        }
        if (self::exists($driver, $key)) return ['ok' => false, 'message' => 'The storage still has the file after the delete.'];
        return ['ok' => true, 'message' => 'Deleted.'];
    }

    /** The first $bytes of a stored file. */
    public static function readHead(string $driver, string $key, int $bytes): string
    {
        if ($driver === 's3') {
            return (string) self::client()->getObject(['Bucket' => self::bucket(), 'Key' => $key, 'Range' => 'bytes=0-' . ($bytes - 1)])['Body'];
        }
        if ($driver === 'server') {
            $data = FileGateway::validKey($key) ? @file_get_contents(self::gateway()->path($key), false, null, 0, $bytes) : false;
            if ($data === false) throw new \RuntimeException('File not found on the server.');
            return $data;
        }
        $r = Http::withHeaders(['Range' => 'bytes=0-' . ($bytes - 1)])->timeout(60)->get(self::gatewayUrl($driver, 'GET', $key, 5));
        if (!$r->successful()) throw new \RuntimeException('The clinic file server did not return the file (' . $r->status() . ').');
        return $r->body();
    }

    /** Top-level folders result files live in: the shared one, plus the older layouts. */
    public static function storedRoots(): array
    {
        return [self::rootFolder(), 'scan-results', 'dicom'];
    }

    /**
     * Every stored result file: [['key', 'size', 'mtime'], ...]. Unfinished uploads show as keys ending in ".part".
     * Null when this storage cannot be listed (the remote clinic file server only answers for a key it is given).
     */
    public static function listObjects(string $driver, int $max = 200000): ?array
    {
        $out = [];
        if ($driver === 'server') {
            $root = rtrim(str_replace('\\', '/', (string) config('services.scan_files.root')), '/');
            foreach (self::storedRoots() as $top) {
                $base = $root . '/' . $top;
                if (!is_dir($base)) continue;
                $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
                foreach ($it as $f) {
                    if (!$f->isFile()) continue;
                    $out[] = ['key' => ltrim(substr(str_replace('\\', '/', $f->getPathname()), strlen($root)), '/'), 'size' => $f->getSize(), 'mtime' => $f->getMTime()];
                    if (count($out) >= $max) return $out;
                }
            }
            return $out;
        }
        if ($driver === 's3') {
            foreach (self::storedRoots() as $top) {
                foreach (self::client()->getPaginator('ListObjectsV2', ['Bucket' => self::bucket(), 'Prefix' => $top . '/']) as $page) {
                    foreach (($page['Contents'] ?? []) as $o) {
                        $out[] = ['key' => $o['Key'], 'size' => (int) $o['Size'], 'mtime' => $o['LastModified']->getTimestamp()];
                        if (count($out) >= $max) return $out;
                    }
                }
            }
            return $out;
        }
        return null;
    }

    /** Free and total bytes of the disk behind the hosting/clinic server folder, or null when unknown. */
    public static function diskSpace(): ?array
    {
        $root = (string) config('services.scan_files.root');
        $dir = is_dir($root) ? $root : dirname($root);
        $free = @disk_free_space($dir);
        $total = @disk_total_space($dir);
        return $free !== false && $total !== false ? ['free' => (int) $free, 'total' => (int) $total] : null;
    }

    private static function human(float $bytes): string
    {
        return $bytes >= 1073741824 ? round($bytes / 1073741824, 1) . ' GB' : round($bytes / 1048576) . ' MB';
    }

    /** Writes, reads back and deletes a tiny file; returns [ok, message]. */
    public static function test(string $driver): array
    {
        if ($driver === 'gdrive') return [true, 'Google Drive is checked when you sign in on the upload screen.'];
        if (!self::configured($driver)) {
            return [false, $driver === 's3'
                ? 'Amazon S3 is not set up yet: enter the bucket, region and access key under Storage settings > Amazon S3 (owners only), or set AWS_ACCESS_KEY_ID, AWS_SECRET_ACCESS_KEY, AWS_DEFAULT_REGION and AWS_BUCKET in the server .env.'
                : 'ONPREM_URL and ONPREM_SECRET (32 characters or more) must be set in the server .env.'];
        }
        $key = 'connection-test/' . Str::uuid() . '.txt';
        try {
            if ($driver === 's3') {
                $disk = Storage::disk('s3');
                $disk->put($key, 'ok');
                $back = $disk->get($key);
                $disk->delete($key);
                $where = 'bucket ' . self::bucket() . ' (' . config('filesystems.disks.s3.region') . ')';
            } elseif ($driver === 'server') {
                $path = self::gateway()->path($key);
                if (!is_dir(dirname($path))) mkdir(dirname($path), 0750, true);
                file_put_contents($path, 'ok');
                $back = file_get_contents($path);
                unlink($path);
                $free = @disk_free_space(config('services.scan_files.root'));
                $where = 'the hosting server folder' . ($free ? ' (' . self::human($free) . ' free on the disk; your plan quota may be lower)' : '');
            } else {
                $put = Http::timeout(20)->withBody('ok', 'application/octet-stream')->put(self::gatewayUrl($driver, 'PUT', $key, 5));
                if (!$put->successful()) return [false, 'The clinic file server refused to write (HTTP ' . $put->status() . '). Check ONPREM_SECRET and folder permissions.'];
                $back = Http::timeout(20)->get(self::gatewayUrl($driver, 'GET', $key, 5))->body();
                Http::timeout(20)->delete(self::gatewayUrl($driver, 'DELETE', $key, 5));
                $where = 'the clinic file server';
            }
            return $back === 'ok' ? [true, 'Connected to ' . $where . '.'] : [false, 'The test file could not be read back.'];
        } catch (\Throwable $e) {
            return [false, self::LABELS[$driver] . ' error: ' . $e->getMessage()];
        }
    }
}
