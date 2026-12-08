<?php

namespace App\Support;

/**
 * A small signed-URL file store (PUT in chunks, GET with ranges, HEAD, DELETE) over a folder.
 * Framework-free on purpose: the website uses it for "storage on the hosting server", and the same file
 * runs on the clinic's own file server (onprem-gateway/). Every request needs an expiring HMAC signature.
 */
class FileGateway
{
    const TYPES = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp',
        'pdf' => 'application/pdf', 'dcm' => 'application/dicom', 'dicom' => 'application/dicom',
    ];
    const BLOCKED = '/\.(php\d?|phtml|phar|htaccess|user\.ini|cgi|pl|asp|aspx|jsp)$/i';

    private $root;
    private $secret;
    private $origins;

    public function __construct(string $root, string $secret, array $origins = [])
    {
        $this->root = rtrim($root, '/\\');
        $this->secret = $secret;
        $this->origins = $origins;
    }

    private static function sign(string $secret, string $method, string $key, int $expires, string $name, string $download): string
    {
        return hash_hmac('sha256', implode("\n", [$method, $key, $expires, $name, $download]), $secret);
    }

    /** A URL that allows exactly one method (GET also allows HEAD) on one key until it expires. */
    public static function url(string $base, string $secret, string $method, string $key, int $ttl, string $name = '', bool $download = false): string
    {
        $e = time() + $ttl;
        $d = $download ? '1' : '';
        $q = ['k' => $key, 'e' => $e, 's' => self::sign($secret, $method, $key, $e, $name, $d)];
        if ($name !== '') $q['n'] = $name;
        if ($download) $q['d'] = '1';
        return $base . (strpos($base, '?') === false ? '?' : '&') . http_build_query($q, '', '&', PHP_QUERY_RFC3986);
    }

    public static function validKey(string $key): bool
    {
        return strlen($key) <= 500 && preg_match('#^[A-Za-z0-9._-]+(/[A-Za-z0-9._-]+)*$#', $key)
            && !preg_match('#(^|/)\.{1,2}(/|$)#', $key) && !preg_match(self::BLOCKED, $key);
    }

    public function path(string $key): string
    {
        return $this->root . '/' . $key;
    }

    /**
     * @param array  $query  query string parameters (k, e, s, n, d, offset, total)
     * @param string $input  where the request body can be read from
     * @return array [status, headers, body] where body is a string, a callable that echoes, or null
     */
    public function handle(string $method, array $query, ?string $range = null, ?string $origin = null, string $input = 'php://input'): array
    {
        $method = strtoupper($method);
        $headers = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'];
        if ($origin && (in_array('*', $this->origins, true) || in_array($origin, $this->origins, true))) {
            $headers += [
                'Access-Control-Allow-Origin' => $origin, 'Vary' => 'Origin',
                'Access-Control-Allow-Methods' => 'GET, HEAD, PUT, DELETE, OPTIONS',
                'Access-Control-Allow-Headers' => 'Content-Type, Range',
                'Access-Control-Expose-Headers' => 'Content-Length, Content-Range',
                'Access-Control-Max-Age' => '3000',
            ];
        }
        if ($method === 'OPTIONS') return [204, $headers, null];

        $key = (string) ($query['k'] ?? '');
        $expires = (int) ($query['e'] ?? 0);
        $name = (string) ($query['n'] ?? '');
        $download = (string) ($query['d'] ?? '');
        $signedFor = $method === 'HEAD' ? 'GET' : $method;
        $expected = self::sign($this->secret, $signedFor, $key, $expires, $name, $download);
        if ($this->secret === '' || $expires < time() || !hash_equals($expected, (string) ($query['s'] ?? ''))) {
            return $this->error(403, 'Invalid or expired link.', $headers);
        }
        if (!self::validKey($key)) return $this->error(400, 'Invalid file name.', $headers);
        $path = $this->path($key);

        if ($method === 'PUT') return $this->put($path, $query, $input, $headers);
        if (!is_file($path)) return $this->error(404, 'File not found.', $headers);
        if ($method === 'DELETE') {
            @unlink($path);
            return [204, $headers, null];
        }
        if ($method !== 'GET' && $method !== 'HEAD') return $this->error(405, 'Method not allowed.', $headers);
        return $this->get($method, $path, $key, $name, $download === '1', $range, $headers);
    }

    private function error(int $status, string $message, array $headers): array
    {
        return [$status, $headers + ['Content-Type' => 'application/json'], json_encode(['message' => $message])];
    }

    private function put(string $path, array $query, string $input, array $headers): array
    {
        $offset = max(0, (int) ($query['offset'] ?? 0));
        $total = isset($query['total']) ? (int) $query['total'] : null;
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) return $this->error(500, 'Cannot create the folder.', $headers);
        $part = $path . '.part';
        clearstatcache();
        $have = is_file($part) ? filesize($part) : 0;
        if ($offset > 0 && $offset !== $have) return $this->error(409, 'Chunk out of order, expected offset ' . $have . '.', $headers);
        $in = fopen($input, 'rb');
        $out = fopen($part, $offset > 0 ? 'ab' : 'wb');
        if (!$in || !$out) return $this->error(500, 'Cannot write the file.', $headers);
        $copied = stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
        if ($copied === false) return $this->error(500, 'Cannot write the file (disk full?).', $headers);
        $size = $offset + $copied;
        if ($total !== null && $size > $total) {
            @unlink($part);
            return $this->error(400, 'More data than announced.', $headers);
        }
        if ($total === null || $size === $total) {
            if (is_file($path)) @unlink($path);
            if (!rename($part, $path)) return $this->error(500, 'Cannot save the file.', $headers);
            return [201, $headers + ['Content-Type' => 'application/json'], json_encode(['size' => $size, 'complete' => true])];
        }
        return [200, $headers + ['Content-Type' => 'application/json'], json_encode(['size' => $size, 'complete' => false])];
    }

    private function get(string $method, string $path, string $key, string $name, bool $download, ?string $range, array $headers): array
    {
        $size = filesize($path);
        $start = 0;
        $end = $size - 1;
        $status = 200;
        if ($range && preg_match('/^bytes=(\d*)-(\d*)$/', $range, $m) && ($m[1] !== '' || $m[2] !== '')) {
            if ($m[1] === '') $start = max(0, $size - (int) $m[2]);
            else {
                $start = (int) $m[1];
                if ($m[2] !== '') $end = min($end, (int) $m[2]);
            }
            if ($start > $end) return [416, $headers + ['Content-Range' => "bytes */$size"], null];
            $status = 206;
            $headers['Content-Range'] = "bytes $start-$end/$size";
        }
        $ext = strtolower(pathinfo($key, PATHINFO_EXTENSION));
        $type = self::TYPES[$ext] ?? 'application/octet-stream';
        $inline = !$download && isset(self::TYPES[$ext]); // anything else (html, svg, zip...) is only ever downloaded
        $safe = preg_replace('/[^\x20-\x7e]|["\\\\]/', '_', $name !== '' ? $name : basename($key));
        $length = $size > 0 ? $end - $start + 1 : 0;
        $headers += [
            'Content-Type' => $type,
            'Content-Length' => (string) $length,
            'Accept-Ranges' => 'bytes',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment') . '; filename="' . $safe . '"',
        ];
        if ($method === 'HEAD') return [$status, $headers, null];
        return [$status, $headers, function () use ($path, $start, $length) {
            @set_time_limit(0);
            $f = fopen($path, 'rb');
            fseek($f, $start);
            $left = $length;
            while ($left > 0 && !feof($f)) {
                $chunk = fread($f, min(1048576, $left));
                $left -= strlen($chunk);
                echo $chunk;
                flush();
            }
            fclose($f);
        }];
    }
}
