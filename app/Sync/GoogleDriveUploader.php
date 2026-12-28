<?php

namespace App\Sync;

use Illuminate\Support\Facades\Http;

/**
 * Uploads a file to Google Drive from the clinic PC with a service account (no browser sign-in).
 * Share the target Drive folder with the service account's e-mail address ("Editor").
 * Plain REST + a signed JWT, so no extra package is needed.
 */
class GoogleDriveUploader
{
    private $creds;
    private $token;
    private $tokenUntil = 0;

    public function __construct(?string $credentialsPath = null)
    {
        $path = $credentialsPath ?: config('sync.files.gdrive_credentials');
        if (!$path || !is_file($path)) {
            throw new \RuntimeException('SYNC_GDRIVE_CREDENTIALS must point to the service-account JSON file.');
        }
        $this->creds = json_decode(file_get_contents($path), true);
        if (empty($this->creds['client_email']) || empty($this->creds['private_key'])) {
            throw new \RuntimeException('The Google credentials file is not a service-account key.');
        }
    }

    private static function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    private function accessToken(): string
    {
        if ($this->token && time() < $this->tokenUntil - 60) {
            return $this->token;
        }
        $now = time();
        $head = self::b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claim = self::b64(json_encode([
            'iss' => $this->creds['client_email'],
            'scope' => 'https://www.googleapis.com/auth/drive',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ]));
        openssl_sign("$head.$claim", $sig, $this->creds['private_key'], OPENSSL_ALGO_SHA256);
        $res = Http::asForm()->timeout(30)->post('https://oauth2.googleapis.com/token', [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => "$head.$claim." . self::b64($sig),
        ]);
        if (!$res->successful()) {
            throw new \RuntimeException('Google rejected the service account: ' . $res->json('error_description', $res->status()));
        }
        $this->token = $res->json('access_token');
        $this->tokenUntil = $now + (int) $res->json('expires_in', 3600);
        return $this->token;
    }

    /** @return string the Drive file id */
    public function upload(string $path, string $name, string $folderId, ?string $mime = null, ?callable $onProgress = null): string
    {
        $mime = $mime ?: 'application/octet-stream';
        $size = filesize($path);
        $init = Http::withToken($this->accessToken())->timeout(60)
            ->withHeaders(['X-Upload-Content-Type' => $mime, 'X-Upload-Content-Length' => $size])
            ->post('https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&supportsAllDrives=true', [
                'name' => $name,
                'parents' => $folderId ? [$folderId] : [],
            ]);
        if (!$init->successful() || !$init->header('Location')) {
            throw new \RuntimeException('Google Drive refused the upload (' . $init->status() . '): ' . mb_substr($init->body(), 0, 200));
        }
        $session = $init->header('Location');
        $chunk = 8 * 1024 * 1024; // must be a multiple of 256 KB
        $fh = fopen($path, 'rb');
        $offset = 0;
        try {
            do {
                $data = fread($fh, $chunk);
                $len = strlen($data);
                $end = $offset + $len - 1;
                $range = $size === 0 ? 'bytes */0' : "bytes $offset-$end/$size";
                $res = Http::timeout(300)->withHeaders(['Content-Range' => $range])->withBody($data, $mime)->put($session);
                $offset += $len;
                if ($onProgress) $onProgress($offset);
                if ($res->status() === 200 || $res->status() === 201) {
                    return (string) $res->json('id');
                }
                if ($res->status() !== 308) {
                    throw new \RuntimeException('Google Drive upload failed (' . $res->status() . '): ' . mb_substr($res->body(), 0, 200));
                }
            } while ($offset < $size);
        } finally {
            fclose($fh);
        }
        throw new \RuntimeException('Google Drive did not confirm the upload.');
    }
}
