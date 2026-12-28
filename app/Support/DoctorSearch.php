<?php

namespace App\Support;

/**
 * Search + sorting for the doctors directory.
 *
 * Works on plain arrays so it is cheap to unit test. Handles Arabic text
 * (diacritics, alef/yaa/taa-marbuta variants), Arabic-Indic digits, and phone
 * numbers typed in different formats (+20 10..., 010..., 0020 10...).
 */
class DoctorSearch
{
    /** Fields searched by free text. */
    const TEXT_FIELDS = ['name', 'name_ar', 'email', 'address', 'notes', 'keywords', 'clinics_text'];
    const PHONE_FIELDS = ['phone', 'whatsapp', 'phone2', 'clinics_phones'];

    const SORTABLE = ['relevance', 'name', 'name_ar', 'created_at', 'requests_count', 'last_request_at', 'points', 'active'];

    public static function digits($s)
    {
        $s = strtr((string) $s, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
        return $s;
    }

    /** Lowercase, strip Arabic diacritics/tatweel, unify letter variants, collapse spaces. */
    public static function text($s)
    {
        $s = self::digits($s);
        $s = mb_strtolower(trim($s), 'UTF-8');
        $s = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $s);
        $s = strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه', 'ؤ' => 'و', 'ئ' => 'ي']);
        $s = preg_replace('/\s+/u', ' ', $s);
        return $s;
    }

    /** Digits only, Arabic digits converted. */
    public static function phoneDigits($s)
    {
        return preg_replace('/\D+/', '', self::digits($s));
    }

    /**
     * Comparable key for a phone: the last 10 digits, so +20 10x, 0020 10x and 010x all match.
     * Returns '' when there are not enough digits to be a real number.
     */
    public static function phoneKey($s)
    {
        $d = self::phoneDigits($s);
        if (strlen($d) < 7) {
            return '';
        }
        return strlen($d) > 10 ? substr($d, -10) : $d;
    }

    /** Split a query into terms on whitespace, commas, semicolons and Arabic comma. */
    public static function terms($q)
    {
        $q = self::digits($q);
        // A phone number typed with spaces/dashes ("+20 10 1111 2222") is one term, not four keywords.
        if (preg_match('/^[\d\s\-\+\(\)\.]+$/', trim($q)) && strlen(preg_replace('/\D+/', '', $q)) >= 7) {
            return [trim($q)];
        }
        $parts = preg_split('/[\s,;،]+/u', trim($q), -1, PREG_SPLIT_NO_EMPTY);
        return array_values(array_unique($parts));
    }

    /**
     * @param array  $rows  each row: name, name_ar, email, phone, whatsapp, phone2, address, notes,
     *                      keywords, clinics_text, clinics_phones, created_at, requests_count, ...
     * @return array
     */
    public static function run(array $rows, $q = '', $sort = null, $dir = 'asc')
    {
        $terms = self::terms($q);
        $sort = in_array($sort, self::SORTABLE, true) ? $sort : ($terms ? 'relevance' : 'name');
        $dir = strtolower($dir) === 'desc' ? 'desc' : 'asc';

        $scored = [];
        foreach ($rows as $i => $row) {
            $score = 0;
            if ($terms) {
                $score = self::score($row, $terms);
                if ($score === null) {
                    continue; // at least one term did not match
                }
            }
            $scored[] = ['i' => $i, 'score' => $score, 'row' => $row];
        }

        usort($scored, function ($a, $b) use ($sort, $dir) {
            if ($sort === 'relevance') {
                // best match first; ties by name. "dir" flips the whole thing.
                $cmp = $b['score'] <=> $a['score'];
                if ($cmp === 0) {
                    $cmp = strcmp(self::text($a['row']['name'] ?? ''), self::text($b['row']['name'] ?? ''));
                }
                return $dir === 'desc' ? -$cmp : $cmp;
            }
            $x = self::sortValue($a['row'], $sort);
            $y = self::sortValue($b['row'], $sort);
            // empty values always go last, whatever the direction
            $xe = ($x === '' || $x === null);
            $ye = ($y === '' || $y === null);
            if ($xe !== $ye) {
                return $xe ? 1 : -1;
            }
            $cmp = is_numeric($x) && is_numeric($y) ? $x <=> $y : strcmp((string) $x, (string) $y);
            if ($cmp === 0) {
                $cmp = $b['score'] <=> $a['score'];
            } else {
                $cmp = $dir === 'desc' ? -$cmp : $cmp;
            }
            return $cmp !== 0 ? $cmp : $a['i'] <=> $b['i'];
        });

        return array_map(function ($s) {
            $s['row']['score'] = $s['score'];
            return $s['row'];
        }, $scored);
    }

    private static function sortValue(array $row, $sort)
    {
        $v = $row[$sort] ?? null;
        if (in_array($sort, ['name', 'name_ar'], true)) {
            return self::text($v);
        }
        if ($sort === 'active') {
            return $v ? 1 : 0;
        }
        return $v;
    }

    /** null = a term had no match anywhere; otherwise a relevance score. */
    private static function score(array $row, array $terms)
    {
        $name = self::text($row['name'] ?? '');
        $nameAr = self::text($row['name_ar'] ?? '');
        $total = 0;

        foreach ($terms as $term) {
            $best = 0;
            $t = self::text($term);
            $tDigits = self::phoneDigits($term);
            // only digits and phone punctuation, e.g. "0101", "+20 10 1111 2222", "(02) 2333-4444"
            $looksLikePhone = strlen($tDigits) >= 3 && preg_match('/^[\d\s\-\+\(\)\.]+$/', $t);

            if ($looksLikePhone) {
                foreach (self::PHONE_FIELDS as $f) {
                    $hay = self::phoneDigits($row[$f] ?? '');
                    if ($hay === '') {
                        continue;
                    }
                    if (self::phoneKey($hay) !== '' && self::phoneKey($hay) === self::phoneKey($tDigits)) {
                        $best = max($best, 100);
                    } elseif (strpos($hay, $tDigits) !== false) {
                        $best = max($best, 60);
                    }
                }
            }

            // the doctor's ID: "DCTR-00000012", or its eight digits
            if (preg_match('/^(dctr-?\d*|\d{8})$/', $t) && strpos(self::text($row['code'] ?? ''), $t) !== false) {
                $best = 100;
            }

            if ($t !== '') {
                foreach ([$name, $nameAr] as $n) {
                    if ($n === '') {
                        continue;
                    }
                    if ($n === $t) {
                        $best = max($best, 90);
                    } elseif (mb_strpos($n, $t) === 0) {
                        $best = max($best, 80);
                    } elseif (mb_strpos($n, ' ' . $t) !== false) {
                        $best = max($best, 70);
                    } elseif (mb_strpos($n, $t) !== false) {
                        $best = max($best, 50);
                    }
                }
                if (mb_strpos(self::text($row['keywords'] ?? ''), $t) !== false) {
                    $best = max($best, 40);
                }
                foreach (self::TEXT_FIELDS as $f) {
                    if (in_array($f, ['name', 'name_ar', 'keywords'], true)) {
                        continue;
                    }
                    if (mb_strpos(self::text($row[$f] ?? ''), $t) !== false) {
                        $best = max($best, 20);
                    }
                }
            }

            if ($best === 0) {
                return null;
            }
            $total += $best;
        }
        return $total;
    }
}
