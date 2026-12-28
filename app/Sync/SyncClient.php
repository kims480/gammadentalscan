<?php

namespace App\Sync;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Clinic side: push local changes up, then pull online changes down. Safe to run every minute. */
class SyncClient
{
    private function state(string $k, $default = null)
    {
        $v = DB::table('sync_state')->where('k', $k)->value('v');
        return $v === null ? $default : $v;
    }

    private function setState(string $k, $v): void
    {
        DB::table('sync_state')->updateOrInsert(['k' => $k], ['v' => (string) $v]);
    }

    private function headers(string $payload): array
    {
        $t = (string) time();
        $h = ['X-Sync-Time' => $t, 'X-Sync-Signature' => Signature::make((string) config('sync.secret'), $t, $payload)];
        if (config('sync.branch')) $h['X-Sync-Branch'] = (string) config('sync.branch');
        return $h;
    }

    private function url(string $path): string
    {
        return rtrim((string) config('sync.remote_url'), '/') . '/api/sync/' . $path;
    }

    public $reason = '';

    public function online(): bool
    {
        try {
            $res = Http::timeout(6)->withHeaders($this->headers('ping'))->get($this->url('ping'));
            if ($res->status() === 401) {
                $this->reason = 'The online server rejected the signature: SYNC_SECRET differs between the two sides.';
            } elseif ($res->status() === 404) {
                $this->reason = 'The online server has sync switched off (SYNC_ENABLED / SYNC_ROLE=cloud) or the URL is wrong.';
            } elseif (!$res->successful()) {
                $this->reason = 'The online server answered HTTP ' . $res->status() . '.';
            }
            return $res->successful();
        } catch (\Throwable $e) {
            $this->reason = 'The online server is not reachable.';
            return false;
        }
    }

    /**
     * People saved here before this PC had PNT-/DCTR- IDs: ask the online server which ID each one has.
     * An online server that is not updated yet answers 404; they are asked for again on the next sync.
     */
    public function fetchCodes(): int
    {
        $n = 0;
        foreach (['patients', 'doctors'] as $table) {
            foreach (DB::table($table)->whereNull('code')->whereNotNull('uuid')->pluck('uuid')->chunk(500) as $uuids) {
                $body = json_encode(['table' => $table, 'uuids' => $uuids->values()->all()]);
                $res = Http::timeout(60)->withHeaders($this->headers($body) + ['Content-Type' => 'application/json', 'Accept' => 'application/json'])
                    ->withBody($body, 'application/json')->post($this->url('codes'));
                if ($res->status() === 404) return $n;
                $res->throw();
                DB::statement('SET @sync_apply = 1'); // the online server already knows them
                try {
                    foreach ((array) $res->json('codes') as $uuid => $code) {
                        if (DB::table($table)->where('code', $code)->where('uuid', '!=', $uuid)->exists()) continue;
                        $n += DB::table($table)->where('uuid', $uuid)->whereNull('code')->update(['code' => $code]);
                    }
                } finally {
                    DB::statement('SET @sync_apply = NULL');
                }
            }
        }
        return $n;
    }

    /** @return array{pushed:int,pulled:int,conflicts:int,skipped:int} */
    public function run(): array
    {
        $out = ['pushed' => 0, 'pulled' => 0, 'conflicts' => 0, 'skipped' => 0];
        $batch = (int) config('sync.batch');

        // 1) push (clinic wins)
        do {
            $cursor = (int) $this->state('push_cursor', 0);
            $page = (new ChangeExporter())->since($cursor, $batch);
            if ($page['changes']) {
                $body = json_encode(['changes' => $page['changes']]);
                $res = Http::timeout(120)->withHeaders($this->headers($body) + ['Content-Type' => 'application/json', 'Accept' => 'application/json'])
                    ->withBody($body, 'application/json')->post($this->url('push'));
                $res->throw();
                $out['pushed'] += $res->json('applied') ?? 0;
                $out['conflicts'] += $res->json('conflicts') ?? 0;
            }
            $this->setState('push_cursor', $page['cursor']);
        } while ($page['more']);

        // 2) pull; rows edited here and not yet pushed are left alone (clinic wins)
        do {
            $cursor = (int) $this->state('pull_cursor', 0);
            $payload = $cursor . '|' . $batch;
            $res = Http::timeout(120)->withHeaders($this->headers($payload) + ['Accept' => 'application/json'])
                ->get($this->url('pull'), ['cursor' => $cursor, 'limit' => $batch]);
            $res->throw();
            $page = $res->json();
            if (!empty($page['changes'])) {
                $pending = [];
                $local = DB::table('sync_changes')->where('id', '>', (int) $this->state('push_cursor', 0))->get(['tbl', 'uuid']);
                foreach ($local as $l) {
                    $pending[$l->tbl . '|' . $l->uuid] = true;
                }
                $rep = (new ChangeApplier(null, 'pull'))->apply($page['changes'], $pending);
                $out['pulled'] += $rep['applied'];
                $out['skipped'] += $rep['skipped'];
                $out['conflicts'] += $rep['conflicts'];
            }
            $this->setState('pull_cursor', $page['cursor']);
        } while (!empty($page['more']));

        $this->fetchCodes();

        $this->setState('last_sync_at', now()->toIso8601String());
        return $out;
    }
}
