<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Support\Integrations;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

/**
 * The Amazon S3 settings an owner types into Storage settings. They live in the same encrypted store as
 * Admin > Integrations (app_settings, "int.s3.*") and are laid over config('filesystems.disks.s3') at boot by
 * Integrations::apply(), so every S3 code path uses them without any other change.
 * Nothing here ever returns the access key or the secret; only the last four characters of the key id.
 */
class S3Settings
{
    const FIELDS = ['bucket', 'region', 'key', 'secret', 'endpoint', 'path_style'];

    private static function raw(string $field): ?string
    {
        try {
            $v = AppSetting::where('key', 'int.s3.' . $field)->value('value');
        } catch (\Throwable $e) {
            return null;
        }
        return $v === null || $v === '' ? null : (string) $v;
    }

    /** @return array [value|null, undecryptable] */
    private static function open(string $field): array
    {
        $raw = self::raw($field);
        if ($raw === null) return [null, false];
        if (!in_array($field, ['key', 'secret'], true)) return [$raw, false];
        try {
            return [Crypt::decryptString($raw), false];
        } catch (\Throwable $e) {
            return [null, true]; // APP_KEY changed since it was saved
        }
    }

    public static function savedFields(): array
    {
        $out = [];
        foreach (self::FIELDS as $f) {
            if (self::raw($f) !== null) $out[] = $f;
        }
        return $out;
    }

    /** What the page may see. */
    public static function state(): array
    {
        $saved = self::savedFields();
        [$key, $keyBroken] = self::open('key');
        [, $secretBroken] = self::open('secret');
        $cfg = config('filesystems.disks.s3');
        $effKey = (string) ($cfg['key'] ?? '');
        $hintFrom = $key !== null ? $key : $effKey;
        $configured = ScanFileStorage::s3Configured();
        $appSaved = (bool) array_intersect($saved, ['bucket', 'region', 'key', 'secret']);
        return [
            'bucket' => $cfg['bucket'] ?: null,
            'region' => $cfg['region'] ?: null,
            'endpoint' => $cfg['endpoint'] ?: null,
            'path_style' => (bool) ($cfg['use_path_style_endpoint'] ?? false),
            'key_hint' => $hintFrom !== '' ? substr($hintFrom, -4) : null,
            'has_secret' => !empty($cfg['secret']),
            'configured' => $configured,
            'source' => $appSaved ? 'app' : ($configured ? 'env' : 'none'),
            'decrypt_failed' => $keyBroken || $secretBroken,
            'message' => ($keyBroken || $secretBroken)
                ? 'The saved access key could not be read (the server APP_KEY changed after it was saved). Enter the access key id and secret again and save.'
                : null,
        ];
    }

    /**
     * Save the form. Blank key/secret/bucket/region keep what is stored. Returns the names of the fields that changed.
     * @return string[]
     */
    public static function save(array $v): array
    {
        $changed = [];
        $current = config('filesystems.disks.s3');
        $values = [];
        $clear = [];
        foreach (['bucket', 'region'] as $f) {
            $new = trim((string) ($v[$f] ?? ''));
            if ($new === '') continue;
            if ($new !== (string) ($current[$f] ?? '') || self::raw($f) === null) $changed[] = $f;
            $values[$f] = $new;
        }
        foreach (['key', 'secret'] as $f) {
            $new = trim((string) ($v[$f] ?? ''));
            if ($new === '') continue;
            $values[$f] = $new;
            $changed[] = $f === 'key' ? 'access key id' : 'secret';
        }
        $endpoint = trim((string) ($v['endpoint'] ?? ''));
        if ($endpoint === '') {
            if (self::raw('endpoint') !== null) { $clear[] = 'endpoint'; $changed[] = 'endpoint'; }
        } else {
            if ($endpoint !== (string) ($current['endpoint'] ?? '')) $changed[] = 'endpoint';
            $values['endpoint'] = $endpoint;
        }
        $ps = !empty($v['path_style']);
        if ($ps !== (bool) ($current['use_path_style_endpoint'] ?? false)) $changed[] = 'path style';
        $values['path_style'] = $ps ? '1' : '0';

        Integrations::save('s3', $values, $clear);
        self::refresh();
        return array_values(array_unique($changed));
    }

    /** Clear everything saved in the app; the server .env values (if any) take over again. */
    public static function remove(): array
    {
        $had = self::savedFields();
        Integrations::save('s3', [], self::FIELDS);
        self::refresh();
        return $had;
    }

    private static function refresh(): void
    {
        Integrations::apply();
        Storage::forgetDisk('s3'); // the next use builds its client from the new settings
    }

    /**
     * The settings a test should use: what the form says, falling back to what is stored/.env for blank fields.
     * @return array [bucket, region, key, secret, endpoint, path_style]
     */
    public static function effective(array $form): array
    {
        $cfg = config('filesystems.disks.s3');
        $pick = function ($formVal, $cfgVal) {
            $f = trim((string) $formVal);
            return $f !== '' ? $f : (string) ($cfgVal ?? '');
        };
        return [
            'bucket' => $pick($form['bucket'] ?? '', $cfg['bucket'] ?? ''),
            'region' => $pick($form['region'] ?? '', $cfg['region'] ?? ''),
            'key' => $pick($form['key'] ?? '', $cfg['key'] ?? ''),
            'secret' => $pick($form['secret'] ?? '', $cfg['secret'] ?? ''),
            // endpoint/path style are taken from the form as typed (blank = real AWS)
            'endpoint' => trim((string) ($form['endpoint'] ?? '')),
            'path_style' => array_key_exists('path_style', $form) ? !empty($form['path_style']) : (bool) ($cfg['use_path_style_endpoint'] ?? false),
        ];
    }
}
