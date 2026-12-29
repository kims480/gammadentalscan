<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Offer;
use App\Models\ScanRequests;
use App\Models\ServicePackage;
use App\Models\Services;
use App\Models\User;

/**
 * Prices a scan request from the services list (Administration > Services), recognises packages (several services
 * for one price) and applies the best offer the referring doctor or the patient is entitled to. Services are matched to form options by their code.
 */
class Pricing
{
    const PERMISSION = 'view prices';
    const QUADRANTS = ['UR' => 'Upper Right', 'UL' => 'Upper Left', 'LR' => 'Lower Right', 'LL' => 'Lower Left'];

    const TOOTH = 'cbct.tooth.';
    const PACKAGES = 'Packages'; // category of a package that mixes several categories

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
    public static function quote(array $sel, ?int $doctorId, ?string $patientId, string $date): array
    {
        $services = Services::where('available', true)->get();
        $byCode = $services->whereNotNull('code')->keyBy('code');

        $selected = self::selected($sel, $services, $byCode);
        [$lines, $missing] = self::withPackages($selected, $byCode, $services);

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

    /** Everything ticked on the request, one entry per service or tooth: code => name to show when it has no service. */
    private static function selected(array $sel, $services, $byCode): array
    {
        $out = [];
        $add = function (string $code, string $fallback) use (&$out, $services, $byCode) {
            // older requests stored the visible name instead of the key
            if (!$byCode->has($code) && ($s = $services->firstWhere('name', $fallback)) && $s->code) $code = $s->code;
            $out[$code] = $fallback;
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

        $teeth = [];
        foreach (self::ticked($sel['three_d'] ?? null) as $k) {
            if (preg_match('/^GammaTeeth(UR|UL|LR|LL)([1-8])$/', $k, $m)) $teeth[] = $m[1] . $m[2];
        }
        foreach (array_keys(self::QUADRANTS) as $q) {
            for ($n = 1; $n <= 8; $n++) {
                if (in_array($q . $n, $teeth, true)) $out[self::TOOTH . $q . $n] = 'CBCT - ' . self::QUADRANTS[$q] . ' tooth ' . $n;
            }
        }

        foreach (self::ticked($sel['photography'] ?? null) as $k) $add('photo.' . $k, $k);
        foreach (self::ticked($sel['printing'] ?? null) as $k) $add('print.' . $k, $k);
        // "Soft Copy" is the free default of older requests
        foreach (self::ticked($sel['delivery'] ?? null) as $k) {
            if ($k !== 'Soft Copy') $add('delivery.' . $k, $k);
        }
        return $out;
    }

    /** Prices these entries one by one, without packages: [lines, names without a price]. */
    private static function separately(array $selected, $byCode, $services): array
    {
        $lines = [];
        $missing = [];
        $teethDone = false;
        foreach ($selected as $code => $fallback) {
            if (strpos($code, self::TOOTH) === 0) {
                if (!$teethDone) self::cbct($selected, $byCode, $lines, $missing);
                $teethDone = true;
                continue;
            }
            $s = $byCode->get($code) ?: $services->firstWhere('name', $fallback);
            if (!$s || $s->price === null) {
                $missing[] = $s ? $s->name : $fallback;
                continue;
            }
            $lines[] = ['code' => $code, 'label' => $s->name, 'category' => (string) $s->category, 'qty' => 1, 'unit' => (float) $s->price, 'amount' => (float) $s->price];
        }
        return [$lines, $missing];
    }

    /**
     * 3D imaging: every tooth has its own price. A complete quadrant (all 8 teeth) is charged the quadrant
     * price instead, and all 32 teeth the full-mouth price. Without a quadrant or full-mouth price
     * (service removed or switched off) the smaller items are added up.
     */
    private static function cbct(array $selected, $byCode, array &$lines, array &$missing): void
    {
        $chosen = self::teethByQuadrant($selected);
        $line = function (string $code) use ($byCode, &$lines) {
            $s = $byCode->get($code);
            if (!$s || $s->price === null) return false;
            $lines[] = ['code' => $code, 'label' => $s->name, 'category' => '3D Imaging (CBCT)', 'qty' => 1, 'unit' => (float) $s->price, 'amount' => (float) $s->price];
            return true;
        };

        if (array_sum(array_map('count', $chosen)) === 32 && $line('cbct.full')) return;
        foreach ($chosen as $q => $numbers) {
            if (count($numbers) === 8 && $line('cbct.' . $q)) continue;
            foreach ($numbers as $n) {
                if (!$line(self::TOOTH . $q . $n)) $missing[] = 'CBCT - ' . self::QUADRANTS[$q] . ' tooth ' . $n;
            }
        }
    }

    /** ['UR' => [1, 2], ...] */
    private static function teethByQuadrant(array $selected): array
    {
        $out = array_fill_keys(array_keys(self::QUADRANTS), []);
        foreach (array_keys($selected) as $code) {
            if (strpos($code, self::TOOTH) === 0) $out[substr($code, -3, 2)][] = (int) substr($code, -1);
        }
        return $out;
    }

    /**
     * Finds the packages (Administration > Services > Packages) contained in the request and uses them where they
     * help: of all ways to combine them with the single prices, the one that leaves nothing unpriced and costs the
     * patient least. A service is never used twice, and whatever is outside a package keeps its own price.
     */
    private static function withPackages(array $selected, $byCode, $services): array
    {
        [$lines, $missing] = self::separately($selected, $byCode, $services);
        $best = ['rank' => [count($missing), round(array_sum(array_column($lines, 'amount')), 3), 0], 'lines' => $lines, 'missing' => $missing];

        // the biggest packages first; more than a dozen fitting one request would only slow the search down
        $fits = ServicePackage::where('active', true)->orderBy('id')->get()
            ->filter(fn ($p) => self::take($p, $selected, $byCode) !== null)
            ->sortByDesc(fn ($p) => count(self::take($p, $selected, $byCode)))->take(12)->values()->all();

        $try = function (int $from, array $left, array $used) use (&$try, &$best, $fits, $selected, $byCode, $services) {
            for ($i = $from; $i < count($fits); $i++) {
                $codes = self::take($fits[$i], $left, $byCode);
                if ($codes === null) continue;
                $rest = array_diff_key($left, $codes);
                $now = array_merge($used, [self::packageLine($fits[$i], $codes, $byCode, $services)]);
                [$lines, $missing] = self::separately($rest, $byCode, $services);
                $lines = array_merge($now, $lines);
                $rank = [count($missing), round(array_sum(array_column($lines, 'amount')), 3), count($rest) - count($selected)];
                if ($rank < $best['rank']) $best = compact('rank', 'lines', 'missing');
                $try($i + 1, $rest, $now);
            }
        };
        if ($fits) $try(0, $selected, []);
        return [$best['lines'], $best['missing']];
    }

    /** The entries of the request this package would use, or null when the request does not contain all of it. */
    private static function take(ServicePackage $package, array $left, $byCode): ?array
    {
        $used = [];
        $teeth = null;
        foreach ($package->items ?: [] as $item) {
            $code = (string) ($item['code'] ?? '');
            if ($code === ServicePackage::ANY_TEETH) {
                $teeth = $item; // after the fixed items, from what they leave
                continue;
            }
            $codes = [$code];
            if ($code === 'cbct.full') $codes = array_map(fn ($i) => self::TOOTH . array_keys(self::QUADRANTS)[intdiv($i, 8)] . ($i % 8 + 1), range(0, 31));
            elseif (preg_match('/^cbct\.(UR|UL|LR|LL)$/', $code, $m)) $codes = array_map(fn ($n) => self::TOOTH . $m[1] . $n, range(1, 8));
            foreach ($codes as $c) {
                if (!isset($left[$c]) || isset($used[$c])) return null;
                $used[$c] = $left[$c];
            }
        }
        if ($teeth) {
            $free = array_diff_key($left, $used);
            $found = [];
            foreach (self::teethByQuadrant($free) as $q => $numbers) {
                foreach ($numbers as $n) {
                    // a complete quadrant has its own price, so its teeth are used last; then the dearest first
                    $price = optional($byCode->get(self::TOOTH . $q . $n))->price;
                    $found[self::TOOTH . $q . $n] = [count($numbers) === 8 ? 1 : 0, -(float) $price];
                }
            }
            if (count($found) < max(1, (int) ($teeth['min'] ?? 1))) return null;
            if (!empty($teeth['max'])) {
                uasort($found, fn ($a, $b) => $a <=> $b);
                $found = array_slice($found, 0, (int) $teeth['max'], true);
            }
            $used += array_intersect_key($free, $found);
        }
        return $used ?: null;
    }

    private static function packageLine(ServicePackage $package, array $codes, $byCode, $services): array
    {
        [$single] = self::separately($codes, $byCode, $services);
        $includes = [];
        $categories = [];
        foreach ($codes as $code => $fallback) {
            if (strpos($code, self::TOOTH) === 0) continue;
            $s = $byCode->get($code) ?: $services->firstWhere('name', $fallback);
            $includes[] = $s ? $s->name : $fallback;
            $categories[] = $s ? (string) $s->category : '';
        }
        $teeth = [];
        foreach (self::teethByQuadrant($codes) as $q => $numbers) {
            foreach ($numbers as $n) $teeth[] = $q . $n;
        }
        if ($teeth) {
            $includes[] = count($teeth) === 32 ? 'CBCT - Full Mouth' : 'CBCT ' . count($teeth) . (count($teeth) === 1 ? ' tooth: ' : ' teeth: ') . implode(', ', $teeth);
            $categories[] = '3D Imaging (CBCT)';
        }
        $categories = array_values(array_unique(array_filter($categories)));
        return [
            'code' => 'package.PKG-' . $package->id, 'label' => $package->name, 'label_ar' => $package->name_ar,
            'category' => count($categories) === 1 ? $categories[0] : self::PACKAGES, 'categories' => $categories,
            'qty' => 1, 'unit' => (float) $package->price, 'amount' => (float) $package->price,
            'package' => $package->id, 'includes' => $includes,
            'separately' => round(array_sum(array_column($single, 'amount')), 3),
            'no_offer' => !$package->allow_offers,
        ];
    }

    /** The single most valuable offer that applies; offers do not stack. */
    private static function bestOffer(array $lines, ?int $doctorId, ?string $patientId, string $date): ?array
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
                elseif ($patientId && in_array($patientId, $o->patient_ids ?: [], true)) $for = 'patient';
            }
            if (!$for) continue;
            $categories = $o->categories ?: [];
            // a package is already a reduced price: offers leave it alone unless the admin allowed them on it
            $base = array_sum(array_map(fn ($l) => empty($l['no_offer']) && (!$categories || in_array($l['category'], $categories, true)) ? $l['amount'] : 0, $lines));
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
            $scan->getRawOriginal('patient_id') ?: null,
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
