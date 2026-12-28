<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Points;
use App\Models\ScanRequests;
use Illuminate\Support\Facades\Log;

/** Loyalty points: doctors and patients earn on completed requests and ratings, and spend on rewards. */
class Loyalty
{
    const DEFAULTS = ['doctor_request' => 10, 'patient_request' => 5, 'doctor_rating' => 2, 'patient_rating' => 5];
    // lifetime earned points => tier
    const TIERS = [700 => 'Platinum', 300 => 'Gold', 100 => 'Silver', 0 => 'Bronze'];

    public static function rules(): array
    {
        $saved = json_decode((string) AppSetting::read('loyalty_rules'), true) ?: [];
        return array_map('intval', array_merge(self::DEFAULTS, array_intersect_key($saved, self::DEFAULTS)));
    }

    public static function saveRules(array $rules): void
    {
        AppSetting::write('loyalty_rules', json_encode(array_intersect_key($rules, self::DEFAULTS)));
    }

    public static function tier(int $earned): string
    {
        foreach (self::TIERS as $min => $name) {
            if ($earned >= $min) return $name;
        }
        return 'Bronze';
    }

    /** Writes a ledger line once per (person, request, kind). */
    public static function award(array $who, int $requestId, string $kind, int $amount, string $reason): void
    {
        if ($amount <= 0) return;
        Points::firstOrCreate($who + ['request_id' => $requestId, 'kind' => $kind], ['amount' => $amount, 'reason' => $reason]);
    }

    /** Called when a request is completed (Done or Delivered). Never breaks the status change. */
    public static function completed(ScanRequests $scan): void
    {
        try {
            $rules = self::rules();
            $doctor = (int) $scan->getRawOriginal('refered_by');
            $patient = (int) $scan->getRawOriginal('patient_id');
            if ($doctor) self::award(['user_id' => $doctor], $scan->id, 'request', $rules['doctor_request'], 'Completed request ' . \App\Support\PatientName::withRequest($scan->rq_num, optional($scan->patient)->display_name));
            if ($patient) self::award(['patient_id' => $patient], $scan->id, 'request', $rules['patient_request'], 'Scan ' . $scan->rq_num);
        } catch (\Throwable $e) {
            Log::warning('Loyalty points failed: ' . $e->getMessage());
        }
    }

    /** ['balance', 'earned', 'tier'] for ['user_id' => x] or ['patient_id' => x]. */
    public static function summary(array $who): array
    {
        $rows = Points::where($who)->get(['amount', 'kind']);
        $earned = (int) $rows->where('amount', '>', 0)->sum('amount');
        return ['balance' => (int) $rows->sum('amount'), 'earned' => $earned, 'tier' => self::tier($earned)];
    }
}
