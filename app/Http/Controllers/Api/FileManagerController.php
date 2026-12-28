<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ScanRequests;
use App\Models\ScanResults;
use App\Models\User;
use App\Services\ScanFileStorage;
use App\Sync\ClinicFiles;
use App\Support\PatientName;
use Illuminate\Http\Request;

/**
 * File manager: browse what a storage holds as a folder tree (like a file explorer).
 * Every storage keeps <top folder>/<request number>/<file>; files stored before that layout keep their old folder.
 * Google Drive has no path in our records, so its files are shown in the same <top folder>/<request number> tree.
 *  - SUPER_ADMIN, DEVELOPER, ADMIN (a branch's admin sees only the requests of the branch: the request model carries the scope)
 */
class FileManagerController extends Controller
{
    const ROWS_CAP = 50000;

    public function __construct()
    {
        $this->middleware('role:SUPER_ADMIN|DEVELOPER|ADMIN');
    }

    /** The visible, not removed result rows of one storage, each with the folder it is shown in. */
    private function rows(string $driver): array
    {
        $q = ScanResults::query()->whereIn('request_id', ScanRequests::select('id'));
        if ($driver === 'gdrive') {
            $q->where(function ($w) {
                $w->whereNull('storage')->orWhere('storage', 'gdrive');
            });
        } else {
            $q->where('storage', $driver);
        }
        $list = $q->orderBy('id')->limit(self::ROWS_CAP)->get(['id', 'request_id', 's3_key', 'size', 'file_name', 'file_ext', 'uploaded_by', 'comment', 'created_at', 'storage', 'file_id', 'folder_id', 'clinic_key']);
        $rq = ScanRequests::withoutGlobalScopes()->whereIn('id', $list->pluck('request_id')->unique()->all())->pluck('rq_num', 'id');
        $names = PatientName::forRequests($list->pluck('request_id'));
        $root = ScanFileStorage::rootFolder();
        $out = [];
        foreach ($list as $r) {
            $rqNum = $rq[$r->request_id] ?? null;
            $dir = ($driver !== 'gdrive' && $r->s3_key && strpos($r->s3_key, '/') !== false)
                ? substr($r->s3_key, 0, strrpos($r->s3_key, '/'))
                : $root . '/' . ($rqNum ?: 'request-' . $r->request_id);
            $out[] = ['row' => $r, 'dir' => $dir, 'rq' => $rqNum, 'patient' => $names[$r->request_id] ?? null];
        }
        return $out;
    }

    private function dirs(array $rows): array
    {
        $dirs = [];
        foreach ($rows as $e) {
            $parts = explode('/', $e['dir']);
            $path = '';
            foreach ($parts as $i => $p) {
                $parent = $path;
                $path = $path === '' ? $p : $path . '/' . $p;
                if (!isset($dirs[$path])) $dirs[$path] = ['path' => $path, 'name' => $p, 'title' => $p, 'parent' => $parent, 'files' => 0, 'bytes' => 0, 'rq' => null, 'patient' => null, 'legacy' => in_array($parts[0], ['scan-results', 'dicom'], true)];
                $dirs[$path]['files']++;
                $dirs[$path]['bytes'] += (int) $e['row']->size;
            }
            if ($e['rq'] && $dirs[$e['dir']]['rq'] === null) {
                $dirs[$e['dir']]['rq'] = $e['rq'];
                $dirs[$e['dir']]['patient'] = $e['patient'];
                // an older folder is named with the internal request id: show the request number instead
                if ($dirs[$e['dir']]['legacy'] && ctype_digit($dirs[$e['dir']]['name'])) $dirs[$e['dir']]['title'] = $e['rq'] . ' (older folder)';
            }
        }
        ksort($dirs, SORT_NATURAL | SORT_FLAG_CASE);
        return $dirs;
    }

    private function drivers(): array
    {
        $labels = ['server' => ClinicFiles::isClinic() ? 'Clinic file server' : 'Hosting server', 's3' => 'Amazon S3', 'onprem' => 'On-premises file server', 'gdrive' => 'Google Drive'];
        $out = [];
        foreach ($labels as $d => $l) $out[] = ['storage' => $d, 'label' => $l, 'configured' => ScanFileStorage::configured($d) || $d === 'gdrive'];
        return $out;
    }

    /** The whole folder tree of one storage, flat (each folder knows its parent) with file counts and sizes. */
    public function tree(Request $request)
    {
        $data = $request->validate(['storage' => 'required|in:server,s3,onprem,gdrive']);
        $dirs = $this->dirs($this->rows($data['storage']));
        return response()->json(['success' => true, 'storage' => $data['storage'], 'storages' => $this->drivers(), 'root' => ScanFileStorage::rootFolder(), 'folders' => array_values($dirs)]);
    }

    /**
     * The right-hand side: the files of one folder (path), or the search result across the whole storage (q):
     * files whose name, comment or request number matches, plus the folders whose name matches.
     */
    public function contents(Request $request)
    {
        $data = $request->validate([
            'storage' => 'required|in:server,s3,onprem,gdrive',
            'path' => 'nullable|string|max:500',
            'q' => 'nullable|string|max:100',
            'sort' => 'nullable|in:name,size,date',
            'dir' => 'nullable|in:asc,desc',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:10|max:200',
        ]);
        $rows = $this->rows($data['storage']);
        $path = trim((string) ($data['path'] ?? ''), '/');
        abort_if(strpos($path, '..') !== false, 422, 'Invalid folder.');
        $term = mb_strtolower(trim((string) ($data['q'] ?? '')));
        $dirs = $this->dirs($rows);

        if ($term !== '') {
            $hit = array_filter($rows, function ($e) use ($term) {
                $r = $e['row'];
                return strpos(mb_strtolower((string) $r->file_name), $term) !== false
                    || strpos(mb_strtolower((string) $r->comment), $term) !== false
                    || strpos(mb_strtolower((string) $e['rq']), $term) !== false
                    || strpos(mb_strtolower((string) $e['patient']), $term) !== false
                    || strpos(mb_strtolower(basename((string) $r->s3_key)), $term) !== false;
            });
            $folders = array_values(array_filter($dirs, function ($d) use ($term) {
                return strpos(mb_strtolower($d['name']), $term) !== false || strpos(mb_strtolower((string) $d['patient']), $term) !== false;
            }));
        } else {
            $hit = array_filter($rows, function ($e) use ($path) {
                return $e['dir'] === $path;
            });
            $folders = array_values(array_filter($dirs, function ($d) use ($path) {
                return $d['parent'] === $path;
            }));
        }
        $items = array_values($hit);
        $sort = $data['sort'] ?? 'name';
        $mul = ($data['dir'] ?? 'asc') === 'desc' ? -1 : 1;
        usort($items, function ($a, $b) use ($sort, $mul) {
            if ($sort === 'size') $c = (int) $a['row']->size <=> (int) $b['row']->size;
            elseif ($sort === 'date') $c = strtotime((string) $a['row']->created_at) <=> strtotime((string) $b['row']->created_at);
            else $c = strnatcasecmp((string) $a['row']->file_name, (string) $b['row']->file_name);
            return $mul * $c ?: ($a['row']->id <=> $b['row']->id);
        });
        $per = (int) ($data['per_page'] ?? 50);
        $page = max(1, (int) ($data['page'] ?? 1));
        $total = count($items);
        $slice = array_slice($items, ($page - 1) * $per, $per);
        $who = User::whereIn('id', array_filter(array_map(function ($e) {
            return $e['row']->uploaded_by;
        }, $slice)))->pluck('name', 'id');
        return response()->json([
            'success' => true,
            'path' => $path,
            'searching' => $term !== '',
            'folders' => array_slice($folders, 0, 300),
            'files' => array_map(function ($e) use ($who) {
                $r = $e['row'];
                return [
                    'id' => $r->id,
                    'request_id' => $r->request_id,
                    'rq_num' => $e['rq'],
                    'patient' => $e['patient'],
                    'folder' => $e['dir'],
                    'file_name' => $r->file_name,
                    'stored_name' => $r->s3_key ? basename($r->s3_key) : null,
                    'ext' => $r->file_ext,
                    'size' => $r->size,
                    'comment' => $r->comment,
                    'uploaded_by' => $who[$r->uploaded_by] ?? null,
                    'created_at' => $r->created_at ? $r->created_at->toIso8601String() : null,
                    'storage' => $r->storage ?: 'gdrive',
                    'view_link' => $r->view_link,
                    'download_link' => $r->download_link,
                ];
            }, $slice),
            'meta' => ['total' => $total, 'page' => $page, 'per_page' => $per, 'last_page' => (int) max(1, ceil($total / $per))],
        ]);
    }
}
