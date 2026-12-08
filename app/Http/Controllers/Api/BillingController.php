<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Payment;
use App\Models\ScanRequests;
use App\Services\Pricing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Billing: a request with a saved price is a bill, payments are recorded against it.
 * Staff with the "view prices" permission only; voiding a payment is for the owners.
 */
class BillingController extends Controller
{
    const CANCELLED = [9, 10]; // rejected, canceled

    public function __construct()
    {
        $this->middleware('role:SUPER_ADMIN|DEVELOPER|ADMIN');
        $this->middleware(function ($request, $next) {
            abort_unless(Pricing::allowed(Auth::user()), 403, 'You do not have permission to see prices.');
            return $next($request);
        });
    }

    private function today(): string
    {
        return now(config('app.clinic_timezone'))->toDateString();
    }

    private function row(ScanRequests $scan, $payments): array
    {
        $price = json_decode((string) $scan->getRawOriginal('pricing'), true) ?: null;
        $total = (float) ($price['total'] ?? 0);
        $paid = round($payments->sum('amount'), 3);
        $balance = round($total - $paid, 3);
        $cancelled = $scan->trashed() || in_array((int) $scan->getRawOriginal('status'), self::CANCELLED, true);
        $status = $cancelled ? 'cancelled' : ($balance <= 0 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid'));

        return [
            'id' => $scan->id,
            'rq_num' => trim((string) $scan->rq_num),
            'date' => optional($scan->created_at)->timezone(config('app.clinic_timezone'))->toDateString(),
            'patient_id' => $scan->getRawOriginal('patient_id'),
            'patient' => trim(optional($scan->patient)->name_en . ' ' . optional($scan->patient)->name_ar),
            'phone' => optional($scan->patient)->telephone,
            'doctor' => optional($scan->user)->name,
            'categories' => array_values(array_unique(array_column($price['lines'] ?? [], 'category'))),
            'subtotal' => (float) ($price['subtotal'] ?? 0),
            'discount' => (float) ($price['offer']['amount'] ?? 0),
            'total' => $total,
            'paid' => $paid,
            // nothing is owed on a cancelled request
            'balance' => $cancelled ? 0 : max($balance, 0),
            'status' => $status,
        ];
    }

    public function index(Request $request)
    {
        $range = $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date']);
        $tz = config('app.clinic_timezone');
        $between = function ($query) use ($range, $tz) {
            if (!empty($range['from'])) $query->where('created_at', '>=', \Carbon\Carbon::parse($range['from'], $tz)->startOfDay()->utc());
            if (!empty($range['to'])) $query->where('created_at', '<=', \Carbon\Carbon::parse($range['to'], $tz)->endOfDay()->utc());
            return $query;
        };

        $payments = Payment::all()->groupBy('scan_request_id');

        // deleted requests stay listed while money is recorded on them
        $scans = $between(ScanRequests::withTrashed()->with(['patient', 'user'])->whereNotNull('pricing'))
            ->orderByDesc('id')->get()
            ->filter(fn ($s) => !$s->trashed() || $payments->has($s->id));

        $bills = $scans->map(fn ($s) => $this->row($s, $payments->get($s->id, collect())))->values();
        $live = $bills->where('status', '!=', 'cancelled');

        $categories = [];
        foreach ($scans as $s) {
            if ($s->trashed() || in_array((int) $s->getRawOriginal('status'), self::CANCELLED, true)) continue;
            foreach (json_decode((string) $s->getRawOriginal('pricing'), true)['lines'] ?? [] as $line) {
                $name = $line['category'] ?: 'Other';
                $categories[$name] = round(($categories[$name] ?? 0) + $line['amount'], 3);
            }
        }
        arsort($categories);

        $shown = Payment::whereIn('scan_request_id', $bills->pluck('id'))->get();
        $today = $this->today();

        $unbilled = $between(ScanRequests::with(['patient', 'user'])->whereNull('pricing')->whereNotIn('status', self::CANCELLED))
            ->orderByDesc('id')->limit(200)->get()
            ->map(fn ($s) => $this->row($s, collect()))->values();

        return response()->json([
            'success' => true,
            'currency' => AppSetting::read('currency', 'EGP'),
            'can_void' => Auth::user()->hasAnyRole(['SUPER_ADMIN', 'DEVELOPER']),
            'bills' => $bills,
            'unbilled' => $unbilled,
            'stats' => [
                'billed' => round($live->sum('total'), 3),
                'discounts' => round($live->sum('discount'), 3),
                'collected' => round($shown->sum('amount'), 3),
                'outstanding' => round($live->sum('balance'), 3),
                'today' => round((float) Payment::whereDate('paid_on', $today)->sum('amount'), 3),
                'month' => round((float) Payment::whereDate('paid_on', '>=', substr($today, 0, 8) . '01')->whereDate('paid_on', '<=', $today)->sum('amount'), 3),
                'counts' => ['unpaid' => $live->where('status', 'unpaid')->count(), 'partial' => $live->where('status', 'partial')->count(), 'paid' => $live->where('status', 'paid')->count()],
            ],
            'categories' => collect($categories)->map(fn ($amount, $name) => compact('name', 'amount'))->values(),
            'methods' => $shown->groupBy('method')->map(fn ($list, $name) => ['name' => $name, 'amount' => round($list->sum('amount'), 3)])->sortByDesc('amount')->values(),
        ]);
    }

    private function detail(ScanRequests $scan): array
    {
        $payments = Payment::withTrashed()->where('scan_request_id', $scan->id)->orderBy('paid_on')->orderBy('id')->get();
        $names = DB::table('users')->whereIn('id', $payments->pluck('created_by')->merge($payments->pluck('voided_by'))->filter())->pluck('name', 'id');
        $price = json_decode((string) $scan->getRawOriginal('pricing'), true);

        return $this->row($scan, $payments->reject->trashed()) + [
            'currency' => $price['currency'] ?? AppSetting::read('currency', 'EGP'),
            'lines' => $price['lines'] ?? [],
            'offer' => $price['offer'] ?? null,
            'payments' => $payments->map(fn ($p) => [
                'id' => $p->id, 'amount' => $p->amount, 'method' => $p->method, 'paid_on' => substr($p->paid_on, 0, 10),
                'note' => $p->note, 'by' => $names[$p->created_by] ?? null,
                'voided' => $p->trashed(), 'voided_by' => $names[$p->voided_by] ?? null,
            ])->values(),
        ];
    }

    private function bill(int $id): ScanRequests
    {
        $scan = ScanRequests::withTrashed()->with(['patient', 'user'])->findOrFail($id);
        abort_unless($scan->getRawOriginal('pricing'), 404, 'This request has no bill yet.');
        return $scan;
    }

    public function show($id)
    {
        return response()->json(['success' => true, 'bill' => $this->detail($this->bill((int) $id))]);
    }

    public function pay(Request $request, $id)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|gt:0|max:9999999',
            'method' => 'required|in:' . implode(',', Payment::METHODS),
            'paid_on' => 'nullable|date|before_or_equal:' . $this->today(),
            'note' => 'nullable|string|max:255',
        ]);

        // the lock stops a double click from taking the same money twice
        return DB::transaction(function () use ($data, $id) {
            ScanRequests::withTrashed()->whereKey($id)->lockForUpdate()->first();
            $scan = $this->bill((int) $id);
            $row = $this->row($scan, Payment::where('scan_request_id', $scan->id)->get());
            abort_if($row['status'] === 'cancelled', 422, 'This request is cancelled.');
            abort_if(round($data['amount'], 3) > $row['balance'], 422, 'The amount is more than the balance of ' . $row['balance'] . '.');

            Payment::create(['scan_request_id' => $scan->id, 'created_by' => Auth::user()->id, 'paid_on' => $data['paid_on'] ?? $this->today()] + $data);
            return response()->json(['success' => true, 'message' => 'Payment recorded.', 'bill' => $this->detail($scan)], 201);
        });
    }

    public function void($paymentId)
    {
        abort_unless(Auth::user()->hasAnyRole(['SUPER_ADMIN', 'DEVELOPER']), 403, 'Only an owner can void a payment.');
        $payment = Payment::findOrFail($paymentId);
        $payment->voided_by = Auth::user()->id;
        $payment->save();
        $payment->delete();
        return response()->json(['success' => true, 'message' => 'Payment voided.', 'bill' => $this->detail($this->bill((int) $payment->scan_request_id))]);
    }
}
