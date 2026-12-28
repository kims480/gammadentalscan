<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\FileLog;
use App\Services\S3Check;
use App\Services\S3Settings;
use Illuminate\Http\Request;

/**
 * Storage settings > Amazon S3 card. Owners only (SUPER_ADMIN, DEVELOPER): these are the keys to the clinic's scan files.
 * No response, log line or error message ever contains the access key or the secret.
 */
class S3SettingsController extends Controller
{
    const RULES = [
        // S3 bucket naming: 3-63 chars, lower-case letters, digits, dots and hyphens, starting and ending with a letter or digit
        'bucket' => ['required', 'string', 'min:3', 'max:63', 'regex:/^[a-z0-9][a-z0-9.-]*[a-z0-9]$/', 'not_regex:/\.\./', 'not_regex:/^\d+\.\d+\.\d+\.\d+$/'],
        'region' => ['required', 'string', 'max:30', 'regex:/^[a-z]{2}(-[a-z]+)+-\d{1,2}$/'],
        'key' => ['nullable', 'string', 'max:128', 'regex:/^[A-Za-z0-9]+$/'],
        'secret' => ['nullable', 'string', 'max:200', 'regex:/^\S+$/'],
        'endpoint' => ['nullable', 'url', 'max:200'],
        'path_style' => ['nullable', 'boolean'],
    ];

    const MESSAGES = [
        'bucket.regex' => 'The bucket name may only use lower-case English letters, digits, dots and hyphens, and must start and end with a letter or digit.',
        'bucket.not_regex' => 'This is not a valid bucket name.',
        'region.regex' => 'The region looks like eu-north-1.',
        'key.regex' => 'The access key id has only English letters and digits.',
        'secret.regex' => 'The secret access key must not contain spaces.',
    ];

    public function __construct()
    {
        $this->middleware('role:SUPER_ADMIN|DEVELOPER');
    }

    public function show()
    {
        return response()->json(['success' => true] + S3Settings::state());
    }

    public function update(Request $request)
    {
        $data = $request->validate(self::RULES, self::MESSAGES);
        $changed = S3Settings::save($data);
        FileLog::record('storage_settings_changed', ['storage' => 's3', 'detail' => 'Saved. Changed: ' . ($changed ? implode(', ', $changed) : 'nothing')]);
        return response()->json(['success' => true, 'message' => 'Amazon S3 settings saved.'] + S3Settings::state());
    }

    public function destroy()
    {
        $had = S3Settings::remove();
        FileLog::record('storage_settings_changed', ['storage' => 's3', 'detail' => 'Saved settings removed (' . ($had ? implode(', ', $had) : 'none were saved') . ')']);
        return response()->json(['success' => true, 'message' => 'The saved Amazon S3 settings were removed.'] + S3Settings::state());
    }

    public function test(Request $request)
    {
        $data = $request->validate(self::RULES + ['origin' => ['nullable', 'url', 'max:200']], self::MESSAGES);
        $origin = $data['origin'] ?? null;
        if (!$origin) $origin = $request->headers->get('Origin') ?: rtrim((string) config('app.url'), '/');
        $p = parse_url($origin);
        $origin = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? 'localhost') . (isset($p['port']) ? ':' . $p['port'] : '');

        $cfg = S3Settings::effective($data);
        $checks = app(S3Check::class)->run($cfg, $origin);
        $failed = array_values(array_map(fn ($c) => $c['id'], array_filter($checks, fn ($c) => $c['status'] === 'fail')));
        FileLog::record('storage_settings_tested', ['storage' => 's3', 'detail' => $failed ? 'Failed: ' . implode(', ', $failed) : 'All checks passed']);
        return response()->json([
            'success' => true,
            'all_ok' => !$failed,
            'checks' => $checks,
            'origin' => $origin,
        ]);
    }
}
