<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** One rule for a patient's name everywhere: the Arabic name first, the English one only when there is no Arabic. */
class PatientName
{
    const ARABIC = '/\p{Arabic}/u';

    public static function isArabic($v): bool
    {
        return is_string($v) && preg_match(self::ARABIC, $v) === 1;
    }

    public static function display($ar, $en): string
    {
        $ar = trim((string) $ar);
        return $ar !== '' ? $ar : trim((string) $en);
    }

    /** Arabic and English together, for lists people search in: "محمد علي - Mohamed Ali". */
    public static function label($ar, $en): string
    {
        $main = self::display($ar, $en);
        $en = trim((string) $en);
        return $en !== '' && $en !== $main ? $main . ' - ' . $en : $main;
    }

    /** "RQ-20261228-000001 · محمد علي": a request is never named by its number alone. */
    public static function withRequest($rq, $name): string
    {
        return trim((string) $rq) . ($name ? ' · ' . $name : '');
    }

    /** scan request id => patient name, for lists that only hold request ids. */
    public static function forRequests($requestIds): array
    {
        $ids = collect($requestIds)->filter()->unique()->values()->all();
        $out = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            $rows = DB::table('scan_requests')->join('patients', 'patients.id', '=', 'scan_requests.patient_id')
                ->whereIn('scan_requests.id', $chunk)->get(['scan_requests.id', 'patients.name_ar', 'patients.name_en']);
            foreach ($rows as $r) $out[$r->id] = self::display($r->name_ar, $r->name_en);
        }
        return $out;
    }

    /** Request ids whose patient's name (either language) or ID matches: `$q->orWhereIn('request_id', ...)`. */
    public static function requestIdsLike(string $like)
    {
        return DB::table('scan_requests')->join('patients', 'patients.id', '=', 'scan_requests.patient_id')
            ->where(function ($w) use ($like) {
                $w->where('patients.name_ar', 'like', $like)->orWhere('patients.name_en', 'like', $like)->orWhere('patients.code', 'like', $like);
            })->select('scan_requests.id');
    }
}
