<?php

namespace App\Sync;

use App\Models\ScanResults;
use App\Services\ScanFileStorage;
use Illuminate\Support\Facades\Http;

/** Clinic side: uploads the files whose toggle is on to the online storage, then tells the online row where they are. */
class FilePusher
{
    public function pending()
    {
        return ScanResults::where('push_to_cloud', 1)->whereNull('pushed_at')->whereNotNull('clinic_key')->orderBy('id');
    }

    private function post(string $path, array $body)
    {
        $json = json_encode($body);
        $t = (string) time();
        return Http::timeout(60)->withHeaders([
            'X-Sync-Time' => $t,
            'X-Sync-Signature' => Signature::make((string) config('sync.secret'), $t, $json),
            'Accept' => 'application/json',
        ])->withBody($json, 'application/json')->post(rtrim((string) config('sync.remote_url'), '/') . '/api/sync/files/' . $path);
    }

    /** @return array{pushed:int, failed:int, waiting:int} */
    public function run(int $limit = 20): array
    {
        $out = ['pushed' => 0, 'failed' => 0, 'waiting' => 0];
        foreach ($this->pending()->limit($limit)->get() as $row) {
            try {
                $this->push($row);
                $row->forceFill(['pushed_at' => now(), 'push_error' => null])->save();
                $out['pushed']++;
            } catch (RetryLater $e) {
                $row->forceFill(['push_error' => mb_substr($e->getMessage(), 0, 255)])->save();
                $out['waiting']++;
            } catch (\Throwable $e) {
                $row->forceFill(['push_error' => mb_substr($e->getMessage(), 0, 255)])->save();
                $out['failed']++;
            }
        }
        return $out;
    }

    private function push(ScanResults $row): void
    {
        $path = ScanFileStorage::gateway()->path((string) $row->clinic_key);
        if (!is_file($path)) {
            throw new \RuntimeException('The file is missing from the clinic file server.');
        }
        if (config('sync.files.target') === 'gdrive') {
            $id = (new GoogleDriveUploader())->upload($path, (string) $row->file_name, (string) config('sync.files.gdrive_folder'), $this->mime($row));
            $res = $this->post('complete', ['uuid' => $row->uuid, 'storage' => 'gdrive', 'file_id' => $id, 'folder_id' => config('sync.files.gdrive_folder')]);
            $this->expect($res, 'complete');
            return;
        }
        $res = $this->post('presign', ['uuid' => $row->uuid, 'name' => $row->file_name, 'type' => $this->mime($row)]);
        if ($res->status() === 409 && $res->json('retry')) {
            throw new RetryLater('Waiting for the file record to sync first.');
        }
        $this->expect($res, 'presign');
        $plan = $res->json();
        $this->put($plan, $path, $this->mime($row));
        $this->expect($this->post('complete', ['uuid' => $row->uuid, 'storage' => $plan['storage'], 'key' => $plan['key']]), 'complete');
    }

    private function mime(ScanResults $row): string
    {
        return \App\Support\FileGateway::TYPES[strtolower((string) $row->file_ext)] ?? 'application/octet-stream';
    }

    private function expect($res, string $step): void
    {
        if (!$res->successful()) {
            throw new \RuntimeException("Online server refused $step: " . ($res->json('message') ?: 'HTTP ' . $res->status()));
        }
    }

    private function put(array $plan, string $path, string $mime): void
    {
        $size = filesize($path);
        if (empty($plan['chunked'])) { // S3: one signed PUT
            $res = Http::timeout(3600)->withHeaders(['Content-Type' => $mime])->withBody(file_get_contents($path), $mime)->put($plan['url']);
            if (!$res->successful()) {
                throw new \RuntimeException('Upload to online storage failed (HTTP ' . $res->status() . ').');
            }
            return;
        }
        $chunk = (int) config('sync.files.chunk');
        $fh = fopen($path, 'rb');
        $offset = 0;
        try {
            do {
                $data = fread($fh, $chunk);
                $url = $plan['url'] . (strpos($plan['url'], '?') === false ? '?' : '&') . 'offset=' . $offset . '&total=' . $size;
                $res = Http::timeout(600)->withBody($data, 'application/octet-stream')->put($url);
                if (!$res->successful()) {
                    throw new \RuntimeException('Upload to online storage failed (HTTP ' . $res->status() . ': ' . mb_substr($res->body(), 0, 120) . ').');
                }
                $offset += strlen($data);
            } while ($offset < $size);
        } finally {
            fclose($fh);
        }
    }
}
