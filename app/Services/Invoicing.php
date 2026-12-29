<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Bill;

/**
 * Turns a saved price into invoice figures.
 *
 * Per line: price - offer share - company contract discount - direct discount = taxable, then VAT.
 * Cash: the patient owes everything. Insurance: categories the company excludes are paid by the patient;
 * on the rest the patient pays their share (a percentage, optionally capped, or a fixed amount) and the
 * company is billed the remainder.
 */
class Invoicing
{
    const PROFILE = [
        'name_en' => 'Gamma Dental Radiology Center', 'name_ar' => 'مركز جاما لأشعة الوجه والفكين',
        'address_en' => '', 'address_ar' => '', 'phone' => '', 'whatsapp' => '',
        'cr_no' => '', 'tax_card_no' => '', 'vatin' => '', 'vat_percent' => 0, 'vat_code' => 'VATEX',
    ];

    public static function profile(): array
    {
        $saved = json_decode((string) AppSetting::read('invoice_profile', ''), true) ?: [];
        return array_merge(self::PROFILE, array_intersect_key($saved, self::PROFILE));
    }

    private static function round3($v): float
    {
        return round((float) $v, 3);
    }

    /**
     * @param array     $price  the pricing snapshot saved on the request
     * @param Bill|null $bill   how it is invoiced (none = direct cash, no discount)
     * @param float     $vat    VAT percentage
     */
    public static function compute(array $price, ?Bill $bill, float $vat): array
    {
        $source = $price['lines'] ?? [];
        // packages that offers do not touch stay out of the offer's share
        $offered = array_keys(array_filter($source = array_values($source), fn ($l) => empty($l['no_offer'])));
        $gross = array_sum(array_map(fn ($i) => $source[$i]['amount'], $offered));
        $offer = (float) ($price['offer']['amount'] ?? 0);
        $insured = $bill && $bill->mode === 'insurance';
        $rules = $insured ? ($bill->rules ?: []) : [];
        $contract = (float) ($rules['discount_percent'] ?? 0);
        $direct = $bill ? (float) $bill->discount_percent : 0;
        $excluded = $rules['excluded_categories'] ?? [];

        $lines = [];
        $offerLeft = $offer;
        foreach ($source as $i => $l) {
            // the offer is spread over the lines; the last one takes the rounding difference
            $part = !in_array($i, $offered, true) ? 0 : ($i === end($offered) ? $offerLeft : ($gross > 0 ? self::round3($offer * $l['amount'] / $gross) : 0));
            $offerLeft = self::round3($offerLeft - $part);
            $after = $l['amount'] - $part;
            $after -= self::round3($after * $contract / 100);
            $after -= self::round3($after * $direct / 100);
            $taxable = self::round3($after);
            $tax = self::round3($taxable * $vat / 100);
            $lines[] = [
                // the service code without its group: "2d.Digital P.A Cephalometry" keeps the dot in "P.A"
                'code' => strtoupper(preg_replace('/^[^.]+\./', '', (string) $l['code'])),
                'label' => $l['label'], 'category' => $l['category'], 'qty' => $l['qty'],
                'rate' => self::round3($l['unit']), 'gross' => self::round3($l['amount']),
                'discount' => self::round3($l['amount'] - $taxable), 'taxable' => $taxable,
                'vat' => $vat, 'tax' => $tax, 'amount' => self::round3($taxable + $tax),
                // a package with one excluded service in it is not covered as a whole
                'covered' => $insured && !array_intersect(array_merge([$l['category']], $l['categories'] ?? []), $excluded),
                'includes' => $l['includes'] ?? [],
            ];
        }

        $sum = fn (string $key, array $rows = null) => self::round3(array_sum(array_column($rows ?? $lines, $key)));
        $taxableTotal = $sum('taxable');

        $coveredTaxable = $sum('taxable', array_filter($lines, fn ($l) => $l['covered']));
        $share = 0;
        if ($insured) {
            $type = $rules['patient_type'] ?? 'none';
            $value = (float) ($rules['patient_value'] ?? 0);
            if ($type === 'percent') {
                $share = $coveredTaxable * $value / 100;
                if (!empty($rules['patient_max'])) $share = min($share, (float) $rules['patient_max']);
            } elseif ($type === 'fixed') {
                $share = min($value, $coveredTaxable);
            }
        }
        $companyTaxable = self::round3($coveredTaxable - $share);
        $patientTaxable = self::round3($taxableTotal - $companyTaxable);
        $taxTotal = $sum('tax');
        $companyTax = $taxableTotal > 0 ? self::round3($taxTotal * $companyTaxable / $taxableTotal) : 0;

        return [
            'lines' => $lines,
            'gross' => $sum('gross'),
            'offer_discount' => self::round3($offer),
            'discount' => $sum('discount'),
            'taxable' => $taxableTotal,
            'tax' => $taxTotal,
            'total' => self::round3($taxableTotal + $taxTotal),
            'patient_taxable' => $patientTaxable,
            'patient_tax' => self::round3($taxTotal - $companyTax),
            'patient_total' => self::round3($patientTaxable + $taxTotal - $companyTax),
            'company_taxable' => $companyTaxable,
            'company_tax' => $companyTax,
            'company_total' => self::round3($companyTaxable + $companyTax),
        ];
    }
}
