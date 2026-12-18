<?php

namespace App\Sync;

use App\Models\AppSetting;

/** Clinic-side rules for scan files: stored locally first, optionally pushed online later. */
class ClinicFiles
{
    public static function isClinic(): bool
    {
        return (bool) config('sync.enabled') && config('sync.role') === 'clinic';
    }

    public static function pushDefault(): bool
    {
        try {
            $v = AppSetting::read('sync_push_default', null);
        } catch (\Throwable $e) {
            $v = null;
        }
        return $v === null ? (bool) config('sync.files.push_default') : filter_var($v, FILTER_VALIDATE_BOOLEAN);
    }

    public static function setPushDefault(bool $on): void
    {
        AppSetting::write('sync_push_default', $on ? '1' : '0');
    }

    /** Attributes for a freshly saved result row that lives on this clinic's own server. */
    public static function mark(array $attrs, string $key, ?bool $push): array
    {
        return array_merge($attrs, [
            'storage' => 'clinic',        // synced: online it means "at the clinic, not online yet"
            's3_key' => null,
            'clinic_key' => $key,         // local only
            'push_to_cloud' => $push ?? self::pushDefault() ? 1 : 0,
        ]);
    }
}
