<?php

namespace App\Http\Middleware;

use App\Support\PublicCode;
use Closure;
use Illuminate\Http\Request;

/**
 * Checks the IDs in links and forms (PNT-00000001, DCTR-00000001) before a controller sees them: unknown ones stop here,
 * and where a request needs the login behind a doctor, the doctor's ID is turned into it. Only the login has a number.
 */
class ResolvePublicCodes
{
    const FIELDS = ['patient', 'patient_id', 'doctor', 'doctor_id'];
    const LISTS = ['patient_ids', 'doctor_ids'];

    public function handle(Request $request, Closure $next)
    {
        $route = $request->route();
        // /doctors/{doctor} means the doctor's own row; everywhere else a doctor is the user behind it
        $ownRow = $route && preg_match('#(^|/)doctors/\{#', $route->uri()) === 1;
        foreach ($route ? $route->parameters() : [] as $name => $value) {
            $table = PublicCode::tableOf($value);
            if (!$table) continue;
            // a patient's ID in a doctor's link (or the other way round) is a wrong link, not somebody else's record
            $wrong = ($ownRow && $table !== 'doctors') || ($table !== 'patients' && preg_match('#(^|/)patient/\{#', $route->uri()));
            $id = $wrong ? null : PublicCode::resolve($value, !$ownRow);
            if (!$id) return response()->json(['success' => false, 'message' => strtoupper($value) . ' was not found.'], 404);
            $route->setParameter($name, (string) $id);
        }

        $changed = [];
        foreach (self::FIELDS as $f) {
            $v = $request->input($f);
            if (is_array($v) && PublicCode::tableOf($v['id'] ?? null)) {
                $id = $this->of($f, $v['id']);
                if (!$id) return $this->unknown($v['id']);
                $changed[$f] = ['id' => $id] + $v;
            } elseif (PublicCode::tableOf($v)) {
                $id = $this->of($f, $v);
                if (!$id) return $this->unknown($v);
                $changed[$f] = $id;
            }
        }
        foreach (self::LISTS as $f) {
            $list = $request->input($f);
            if (!is_array($list)) continue;
            foreach ($list as $k => $v) {
                if (!PublicCode::tableOf($v)) continue;
                $list[$k] = $this->of($f, $v);
                if (!$list[$k]) return $this->unknown($v);
            }
            $changed[$f] = $list;
        }
        if ($changed) $request->merge($changed);
        return $next($request);
    }

    private function of(string $field, string $code)
    {
        $table = strpos($field, 'patient') === 0 ? 'patients' : 'doctors';
        return PublicCode::tableOf($code) === $table ? PublicCode::resolve($code, true) : null;
    }

    private function unknown(string $code)
    {
        return response()->json(['success' => false, 'message' => strtoupper($code) . ' was not found.'], 422);
    }
}
