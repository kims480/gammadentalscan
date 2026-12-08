<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Offer;
use App\Models\ScanRequests;
use App\Models\Services;
use App\Models\User;

/**
 * Prices a scan request from the services list (Administration > Services) and applies the best offer
 * the referring doctor or the patient is entitled to. Services are matched to form options by their code.
 */
class Pricing
{
    const PERMISSION = 'view prices';
    const QUADRANTS = ['UR' => 'Upper Right', 'UL' => 'Upper Left', 'LR' => 'Lower Right', 'LL' => 'Lower Left'];

    public static function allowed($user): bool
    {
        return $user && $user->getAllPermissions()->contains('name', self::PERMISSION);
    }

    private static function on($value): bool
    {
        return in_array($value, [true, 1, '1', 'true', 'on'], true);
    }

    /** The ticked keys of one section (the form sends {key: "true"|"false"}; old rows may hold a plain string). */
    private static function ticked($section): array
    {
        if (is_string($section)) return trim($section) === '' ? [] : [trim($section)];
        $keys = [];
        foreach ((array) $section as $key => $value) {
            if (self::on($value)) $keys[] = (string) $key;
        }
        return $keys;
    }

    /**
     * @param array $sel  purpose, two_d, three_d, photography, printing, delivery (as stored on a request)
     */
    public static function quote(array $sel, ?int $doctorId, ?int $patientId, string $date): array
    {
        $services = Services::where('available', true)->get();
        $byCode = $services->whereNotNull('code')->keyBy('code');
        $lines = [];
        $missing = [];

        $add = function (string $code, string $fallback, int $qty = 1) use (&$lines, &$missing, $byCode, $services) {
            // by code; older requests stored the visible name instead of the key
            $s = $byCode->get($code) ?: $services->firstWhere('name', $fallback);
            if (!$s || $s->price === null) {
                $missing[] = $s ? $s->name : $fallback;
                return;
            }
            $lines[] = ['code' => $code, 'label' => $s->name, 'category' => (string) $s->category, 'qty' => $qty, 'unit' => (float) $s->price, 'amount' => round($s->price * $qty, 3)];
        };

        foreach (self::ticked($sel['purpose'] ?? null) as $k) $add('purpose.' . $k, $k);

        $two = self::ticked($sel['two_d'] ?? null);
        foreach ($two as $k) {
            if (strpos($k, 'TMJ') !== 0) $add('2d.' . $k, $k);
        }
        $right = in_array('TMJright', $two, true);
        $left = in_array('TMJleft', $two, true);
        if (in_array('TMJboth', $two, true) || ($right && $left)) $add('tmj.both', 'TMJ View - Both');
        elseif ($right) $add('tmj.right', 'TMJ View - Right');
        elseif ($left) $add('tmj.left', 'TMJ View - Left');

        self::cbct(self::ticked($sel['three_d'] ?? null), $byCode, $lines, $missing);

        foreach (self::ticked($sel['photography'] ?? null) as $k) $add('photo.' . $k, $k);
        foreach (self::ticked($sel['printing'] ?? null) as $k) $add('print.' . $k, $k);
        // "Soft Copy" is the free default of older requests
        foreach (self::ticked($sel['delivery'] ?? null) as $k) {
            if ($k !== 'Soft Copy') $add('delivery.' . $k, $k);
        }

        $subtotal = round(array_sum(array_column($lines, 'amount')), 3);
        $offer = self::bestOffer($lines, $doctorId, $patientId, $date);

        return [
            'currency' => AppSetting::read('currency', 'EGP'),
            'lines' => $lines,
            'subtotal' => $subtotal,
            'offer' => $offer,
            'total' => round($subtotal - ($offer['amount'] ?? 0), 3),
            'missing' => array_values(array_unique($missing)),
        ];
    }

    /**
     * 3D imaging: teeth are charged one by one, but a quadrant never costs more than the quadrant price,
     * and the whole selection never more than the full-mouth price.
     */
    private static function cbct(array $keys, $byCode, array &$lines, array &$missing): void
    {
        $count = array_fill_keys(array_keys(self::QUADRANTS), 0);
        foreach ($keys as $k) {
            if (preg_match('/^GammaTeeth(UR|UL|LR|LL)[1-8]$/', $k, $m)) $count[$m[1]]++;
        }
        $teeth = array_sum($count);
        if (!$teeth) return;

        $price = function (string $code) use ($byCode) {
            $s = $byCode->get($code);
            return $s && $s->price !== null ? (float) $s->price : null;
        };
        $tooth = $price('cbct.tooth');
        $found = [];
        foreach ($count as $q => $n) {
            if (!$n) continue;
            $quad = $price('cbct.' . $q);
            $single = $tooth === null ? null : $tooth * $n;
            if ($quad !== null && ($single === null || $quad <= $single || $n === 8)) {
                $found[] = ['cbct.' . $q, 'CBCT - ' . self::QUADRANTS[$q] . ' Quadrant (' . $n . ' ' . ($n === 1 ? 'tooth' : 'teeth') . ')', 1, $quad];
            } elseif ($single !== null) {
                $found[] = ['cbct.tooth', 'CBCT - ' . self::QUADRANTS[$q] . ': single teeth', $n, $tooth];
            } else {
                $missing[] = 'CBCT - ' . self::QUADRANTS[$q];
            }
        }
        $full = $price('cbct.full');
        $sum = array_sum(array_map(fn ($f) => $f[2] * $f[3], $found));
        if ($full !== null && ($teeth === 32 || ($found && $full < $sum))) {
            $found = [['cbct.full', 'CBCT - Full Mouth (' . $teeth . ' teeth)', 1, $full]];
        }
        foreach ($found as [$code, $label, $qty, $unit]) {
            $lines[] = ['code' => $code, 'label' => $label, 'category' => '3D Imaging (CBCT)', 'qty' => $qty, 'unit' => $unit, 'amount' => round($unit * $qty, 3)];
        }
    }

    /** The single most valuable offer that applies; offers do not stack. */
    private static function bestOffer(array $lines, ?int $doctorId, ?int $patientId, string $date): ?array
    {
        $isDoctor = $doctorId && optional(User::find($doctorId))->hasRole('DOCTOR');
        $best = null;
        $offers = Offer::whereNotNull('discount')->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)->get();
        foreach ($offers as $o) {
            $for = null;
            if ($o->audience === 'all') $for = 'everyone';
            elseif ($o->audience === 'doctors' && $isDoctor) $for = 'doctor';
            elseif ($o->audience === 'patients' && $patientId) $for = 'patient';
            elseif ($o->audience === 'selected') {
                if ($doctorId && in_array($doctorId, array_map('intval', $o->doctor_ids ?: []), true)) $for = 'doctor';
                elseif ($patientId && in_array($patientId, array_map('intval', $o->patient_ids ?: []), true)) $for = 'patient';
            }
            if (!$for) continue;
            $categories = $o->categories ?: [];
            $base = array_sum(array_map(fn ($l) => !$categories || in_array($l['category'], $categories, true) ? $l['amount'] : 0, $lines));
            $amount = round($base * $o->discount / 100, 3);
            if ($amount > 0 && (!$best || $amount > $best['amount'])) {
                $best = ['id' => $o->id, 'title' => $o->title, 'discount' => (int) $o->discount, 'amount' => $amount, 'for' => $for];
            }
        }
        return $best;
    }

    /** Quote for a stored request, using the offers that ran on the day it was made. */
    public static function forRequest(ScanRequests $scan): array
    {
        return self::quote(
            [
                'purpose' => $scan->purpose, 'two_d' => $scan->two_d_imaging, 'three_d' => $scan->three_d_imaging,
                'photography' => $scan->photography, 'printing' => $scan->three_d_printing, 'delivery' => $scan->report_type,
            ],
            (int) $scan->getRawOriginal('refered_by') ?: null,
            (int) $scan->getRawOriginal('patient_id') ?: null,
            optional($scan->created_at)->timezone(config('app.clinic_timezone'))->toDateString() ?: now()->toDateString()
        );
    }

    /** Freezes the current price on the request, so later price changes do not alter it. */
    public static function save(ScanRequests $scan, $by): array
    {
        $quote = self::forRequest($scan) + ['saved_at' => now()->toIso8601String(), 'saved_by' => optional($by)->name];
        ScanRequests::whereKey($scan->id)->update(['pricing' => json_encode($quote)]);
        return $quote;
    }
}
