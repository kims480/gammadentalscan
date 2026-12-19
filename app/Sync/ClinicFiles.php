<?php

namespace App\Sync;

use App\Models\AppSetting;
use Illuminate\Support\Facades\DB;

/** Clinic-side rules for scan files: stored locally first, optionally copied online later (to a chosen cloud storage). */
class ClinicFiles
{
    /** Cloud copies a clinic can ask for. 'cloud' (never offered) is the old on/off switch: whatever the online server uses. */
    const TARGETS = ['gdrive', 's3', 'server'];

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
        if (!$on) AppSetting::write('sync_push_target', 'none');
    }

    /** Where the old on/off switch sent files: Google Drive when the clinic PC has its own Drive account set up, else the online server's storage. */
    public static function legacyTarget(): string
    {
        return config('sync.files.target') === 'gdrive' ? 'gdrive' : 'cloud';
    }

    /** The remembered choice for new uploads: a target, or null for "do not copy". */
    public static function defaultTarget(): ?string
    {
        try {
            $v = AppSetting::read('sync_push_target', null);
        } catch (\Throwable $e) {
            $v = null;
        }
        if ($v === 'none') return null;
        if (in_array($v, self::TARGETS, true)) return $v;
        return self::pushDefault() ? self::legacyTarget() : null;
    }

    public static function setDefaultTarget(?string $target): void
    {
        $target = in_array($target, self::TARGETS, true) ? $target : null;
        AppSetting::write('sync_push_target', $target ?: 'none');
        AppSetting::write('sync_push_default', $target ? '1' : '0');
    }

    /** What a file still waiting to be copied online will be sent to (null = nothing to do). */
    public static function targetFor($row): ?string
    {
        if ($row->pushed_at) return null;
        if ($row->push_target) return $row->push_target;
        return $row->push_to_cloud ? self::legacyTarget() : null;
    }

    /** Is the internet link to the online server up, as far as the last sync could tell? */
    public static function cloudReachable(): bool
    {
        try {
            return (string) DB::table('sync_state')->where('k', 'cloud_reachable')->value('v') !== '0';
        } catch (\Throwable $e) {
            return true;
        }
    }

    /**
     * Attributes for a freshly saved result row that lives on this clinic's own server.
     * $target: gdrive | s3 | server | 'none' (do not copy) | null (use $push / the remembered default).
     */
    public static function mark(array $attrs, string $key, ?bool $push, ?string $target = null): array
    {
        if ($target === 'none' || $push === false && $target === null) {
            $target = null;
        } elseif ($target !== null && !in_array($target, self::TARGETS, true)) {
            $target = self::defaultTarget();
        } elseif ($target === null) {
            $target = $push ? (self::defaultTarget() ?: self::legacyTarget()) : self::defaultTarget();
        }
        return array_merge($attrs, [
            'storage' => 'clinic',        // synced: online it means "at the clinic, not online yet"
            's3_key' => null,
            'clinic_key' => $key,         // local only
            'push_to_cloud' => $target ? 1 : 0,
            'push_target' => $target,
        ]);
    }
}
