<?php

namespace App\Support;

use App\Models\AppSetting;
use Illuminate\Support\Facades\Crypt;

/**
 * Integration parameters an administrator can set in the dashboard (Admin > Integrations).
 * A saved value overrides the matching config (and so the .env); an empty one leaves the .env in charge.
 * Secrets are stored encrypted and are never sent back to the browser.
 */
class Integrations
{
    // group => field => [config path, secret?, validation rule]
    const FIELDS = [
        's3' => [
            'key' => ['filesystems.disks.s3.key', true, 'nullable|string|max:200'],
            'secret' => ['filesystems.disks.s3.secret', true, 'nullable|string|max:200'],
            'region' => ['filesystems.disks.s3.region', false, 'nullable|string|max:60|regex:/^[a-z0-9-]+$/'],
            'bucket' => ['filesystems.disks.s3.bucket', false, 'nullable|string|max:100|regex:/^[A-Za-z0-9._-]+$/'],
            'endpoint' => ['filesystems.disks.s3.endpoint', false, 'nullable|url|max:200'],
            'path_style' => ['filesystems.disks.s3.use_path_style_endpoint', false, 'nullable|in:0,1'],
        ],
        'gdrive' => [
            'client_id' => ['services.google_drive.client_id', false, 'nullable|string|max:200'],
            'folder_id' => ['services.google_drive.folder_id', false, 'nullable|string|max:100|regex:/^[A-Za-z0-9_-]+$/'],
            'api_key' => ['services.google_drive.api_key', true, 'nullable|string|max:200'],
        ],
        'email' => [
            'host' => ['mail.mailers.smtp.host', false, 'nullable|string|max:190'],
            'port' => ['mail.mailers.smtp.port', false, 'nullable|integer|min:1|max:65535'],
            'encryption' => ['mail.mailers.smtp.encryption', false, 'nullable|in:tls,ssl'],
            'username' => ['mail.mailers.smtp.username', false, 'nullable|string|max:190'],
            'password' => ['mail.mailers.smtp.password', true, 'nullable|string|max:200'],
            'from_address' => ['mail.from.address', false, 'nullable|email|max:190'],
            'from_name' => ['mail.from.name', false, 'nullable|string|max:100'],
        ],
        'whatsapp' => [
            'enabled' => ['services.whatsapp.enabled', false, 'nullable|in:0,1'],
            'phone_number_id' => ['services.whatsapp.phone_number_id', false, 'nullable|string|max:40|regex:/^\d+$/'],
            'token' => ['services.whatsapp.token', true, 'nullable|string|max:600'],
            'template' => ['services.whatsapp.template', false, 'nullable|string|max:100|regex:/^[a-z0-9_]+$/'],
            'language' => ['services.whatsapp.language', false, 'nullable|string|max:10'],
        ],
        'sms' => [
            'provider' => ['services.sms.provider', false, 'nullable|in:none,twilio,http'],
            'twilio_sid' => ['services.sms.twilio_sid', false, 'nullable|string|max:60|regex:/^[A-Za-z0-9]+$/'],
            'twilio_token' => ['services.sms.twilio_token', true, 'nullable|string|max:100'],
            'twilio_from' => ['services.sms.twilio_from', false, 'nullable|string|max:30'],
            'http_url' => ['services.sms.http_url', true, 'nullable|string|max:600|starts_with:https://'],
            'http_auth' => ['services.sms.http_auth', true, 'nullable|string|max:400'],
        ],
        'onprem' => [
            'url' => ['services.scan_files.onprem_url', false, 'nullable|url|max:200'],
            'secret' => ['services.scan_files.onprem_secret', true, 'nullable|string|min:32|max:200'],
        ],
    ];

    /** Forget what was remembered about the .env values (a new request, or a test starting from scratch). */
    public static function resetOriginals(): void
    {
        self::$original = [];
    }

    /** server/.env values that a saved setting has covered, so removing the setting restores them */
    private static $original = [];

    private static function name(string $group, string $field): string
    {
        return "int.$group.$field";
    }

    private static function stored(): array
    {
        return AppSetting::where('key', 'like', 'int.%')->pluck('value', 'key')->all();
    }

    private static function decode(?string $value, bool $secret): ?string
    {
        if ($value === null || $value === '') return null;
        if (!$secret) return $value;
        try {
            return Crypt::decryptString($value);
        } catch (\Throwable $e) {
            return null; // APP_KEY changed: the secret has to be entered again
        }
    }

    /** Called at boot: saved values take over from config/.env. */
    public static function apply(): void
    {
        try {
            $stored = self::stored();
        } catch (\Throwable $e) {
            return; // database not ready
        }
        if (!$stored) return;
        foreach (self::FIELDS as $group => $fields) {
            foreach ($fields as $field => [$path, $secret]) {
                $v = self::decode($stored[self::name($group, $field)] ?? null, $secret);
                if ($v === null) continue;
                if (!array_key_exists($path, self::$original)) self::$original[$path] = config($path);
                // the AWS client wants a real boolean here, the database keeps "0"/"1"
                config([$path => $path === 'filesystems.disks.s3.use_path_style_endpoint' ? $v === '1' : $v]);
            }
        }
        if (!empty($stored[self::name('email', 'host')])) config(['mail.default' => 'smtp']);
    }

    /** What the settings page may see: plain values, and for secrets only whether one is set. */
    public static function describe(): array
    {
        $stored = self::stored();
        $out = [];
        foreach (self::FIELDS as $group => $fields) {
            foreach ($fields as $field => [$path, $secret]) {
                $saved = !empty($stored[self::name($group, $field)]);
                $effective = config($path);
                $out[$group][$field] = [
                    'secret' => $secret,
                    'value' => $secret ? '' : (string) ($effective ?? ''),
                    'set' => (string) ($effective ?? '') !== '',
                    'source' => $saved ? 'dashboard' : ((string) ($effective ?? '') !== '' ? 'server' : null),
                ];
            }
        }
        return $out;
    }

    private static function forget(string $name, string $path): void
    {
        AppSetting::where('key', $name)->delete();
        if (array_key_exists($path, self::$original)) config([$path => self::$original[$path]]);
    }

    /** Saves one group. Empty secret = keep the current one; names in $clear are removed. */
    public static function save(string $group, array $values, array $clear = []): void
    {
        foreach (self::FIELDS[$group] as $field => [$path, $secret]) {
            $name = self::name($group, $field);
            if (in_array($field, $clear, true)) {
                self::forget($name, $path);
                continue;
            }
            if (!array_key_exists($field, $values)) continue;
            $v = $values[$field] === null ? '' : (string) $values[$field];
            if ($v === '') {
                if (!$secret) self::forget($name, $path);
                continue;
            }
            AppSetting::write($name, $secret ? Crypt::encryptString($v) : $v);
        }
    }
}
