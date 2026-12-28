<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Bill;
use App\Models\Insurer;
use App\Models\Payment;
use App\Models\QueueToken;
use App\Models\ScanRequests;
use App\Services\Invoicing;
use App\Services\Pricing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Billing: a request with a saved price is an invoice, paid by the patient in cash or shared with an
 * insurance company. Staff with the "view prices" permission only; a direct discount also needs
 * "apply discounts"; voiding a payment is for the owners.
 */
class BillingController extends Controller
{
    const CANCELLED = [9, 10]; // rejected, canceled
    const ROLES = 'SUPER_ADMIN|DEVELOPER|ADMIN|CASHIER';

    public function __construct()
    {
        $this->middleware('role:' . self::ROLES);
        $this->middleware(function ($request, $next) {
            abort_unless(Pricing::allowed(Auth::user()), 403, 'You do not have permission to see prices.');
            return $next($request);
        });
    }

    private function today(): string
    {
        return now(config('app.clinic_timezone'))->toDateString();
    }

    private function mayDiscount(): bool
    {
        return Auth::user()->getAllPermissions()->contains('name', 'apply discounts');
    }

    private static function price(ScanRequests $scan): array
    {
        return json_decode((string) $scan->getRawOriginal('pricing'), true) ?: [];
    }

    private function row(ScanRequests $scan, $payments, ?Bill $bill, float $vat): array
    {
        $price = self::price($scan);
        $f = Invoicing::compute($price, $bill, $vat);
        $paid = round($payments->sum('amount'), 3);
        $balance = round($f['patient_total'] - $paid, 3);
        $cancelled = $scan->trashed() || in_array((int) $scan->getRawOriginal('status'), self::CANCELLED, true);
        $status = $cancelled ? 'cancelled' : ($balance <= 0 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid'));

        return [
            'id' => $scan->id,
            'invoice_no' => Bill::invoiceNo($scan->id, $bill),
            'rq_num' => trim((string) $scan->rq_num),
            'date' => optional($scan->created_at)->timezone(config('app.clinic_timezone'))->toDateString(),
            'patient_id' => $scan->getRawOriginal('patient_id'),
            'patient_code' => optional($scan->patient)->code,
            'patient' => $scan->patient ? $scan->patient->display_name : '',
            'phone' => optional($scan->patient)->telephone,
            'doctor' => optional($scan->user)->name,
            'categories' => array_values(array_unique(array_column($price['lines'] ?? [], 'category'))),
            'mode' => $bill ? $bill->mode : 'cash',
            'insurer' => $bill && $bill->mode === 'insurance' ? optional($bill->insurer)->name : null,
            'claimed' => (bool) optional($bill)->claim_id,
            'gross' => $f['gross'],
            'discount' => $f['discount'],
            'total' => $f['total'],
            // nothing is owed on a cancelled request
            'patient_total' => $f['patient_total'],
            'company_total' => $cancelled ? 0 : $f['company_total'],
            'paid' => $paid,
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

        $vat = (float) Invoicing::profile()['vat_percent'];
        $payments = Payment::all()->groupBy('scan_request_id');
        $terms = Bill::with('insurer')->get()->keyBy('scan_request_id');

        // deleted requests stay listed while money is recorded on them
        $scans = $between(ScanRequests::withTrashed()->with(['patient', 'user'])->whereNotNull('pricing'))
            ->orderByDesc('id')->get()
            ->filter(fn ($s) => !$s->trashed() || $payments->has($s->id));

        $bills = $scans->map(fn ($s) => $this->row($s, $payments->get($s->id, collect()), $terms->get($s->id), $vat))->values();
        $live = $bills->where('status', '!=', 'cancelled');

        $categories = [];
        foreach ($scans as $s) {
            if ($s->trashed() || in_array((int) $s->getRawOriginal('status'), self::CANCELLED, true)) continue;
            foreach (self::price($s)['lines'] ?? [] as $line) {
                $name = $line['category'] ?: 'Other';
                $categories[$name] = round(($categories[$name] ?? 0) + $line['amount'], 3);
            }
        }
        arsort($categories);

        $shown = Payment::whereIn('scan_request_id', $bills->pluck('id'))->get();
        $today = $this->today();

        $unbilled = $between(ScanRequests::with(['patient', 'user'])->whereNull('pricing')->whereNotIn('status', self::CANCELLED))
            ->orderByDesc('id')->limit(200)->get()
            ->map(fn ($s) => $this->row($s, collect(), null, $vat))->values();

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
                'insurance' => round($live->sum('company_total'), 3),
                'today' => round((float) Payment::forBranch()->whereDate('paid_on', $today)->sum('amount'), 3),
                'month' => round((float) Payment::forBranch()->whereDate('paid_on', '>=', substr($today, 0, 8) . '01')->whereDate('paid_on', '<=', $today)->sum('amount'), 3),
                'counts' => ['unpaid' => $live->where('status', 'unpaid')->count(), 'partial' => $live->where('status', 'partial')->count(), 'paid' => $live->where('status', 'paid')->count()],
            ],
            'categories' => collect($categories)->map(fn ($amount, $name) => compact('name', 'amount'))->values(),
            'methods' => $shown->groupBy('method')->map(fn ($list, $name) => ['name' => $name, 'amount' => round($list->sum('amount'), 3)])->sortByDesc('amount')->values(),
        ]);
    }

    /** Everything the invoice screen and the printed invoice need. */
    private function detail(ScanRequests $scan): array
    {
        $payments = Payment::withTrashed()->where('scan_request_id', $scan->id)->orderBy('paid_on')->orderBy('id')->get();
        $names = DB::table('users')->whereIn('id', $payments->pluck('created_by')->merge($payments->pluck('voided_by'))->filter())->pluck('name', 'id');
        $price = self::price($scan);
        $bill = Bill::with('insurer')->where('scan_request_id', $scan->id)->first();
        $profile = Invoicing::profile();
        $patient = $scan->patient;
        $dob = $patient ? $patient->getRawOriginal('dob') : null;
        $token = $patient ? QueueToken::where('patient_id', $patient->id)->whereDate('day', optional($scan->created_at)->timezone(config('app.clinic_timezone'))->toDateString())->orderByDesc('id')->first() : null;
        // what was typed last time for this patient saves typing it again
        $previous = $bill ?: ($patient ? Bill::whereIn('scan_request_id', ScanRequests::where('patient_id', $patient->id)->pluck('id'))->orderByDesc('id')->first() : null);

        return $this->row($scan, $payments->reject->trashed(), $bill, (float) $profile['vat_percent']) + [
            'currency' => $price['currency'] ?? AppSetting::read('currency', 'EGP'),
            'figures' => Invoicing::compute($price, $bill, (float) $profile['vat_percent']),
            'offer' => $price['offer'] ?? null,
            'terms' => [
                'mode' => $bill ? $bill->mode : 'cash',
                'discount_percent' => $bill ? $bill->discount_percent : 0,
                'discount_reason' => optional($bill)->discount_reason,
                'insurer_id' => optional($bill)->insurer_id,
                'policy_no' => optional($previous)->policy_no,
                'certificate_no' => optional($previous)->certificate_no,
                'employee_no' => optional($previous)->employee_no,
                'class_name' => optional($previous)->class_name,
                'approval_no' => optional($bill)->approval_no,
                'id_card' => optional($previous)->id_card,
                'nationality' => optional($previous)->nationality,
            ],
            'company' => $bill && $bill->insurer ? $bill->insurer->only(['name', 'name_ar', 'vatin', 'address', 'phone', 'credit_days']) : null,
            'person' => [
                'file_no' => optional($patient)->code,
                'gender' => optional($patient)->gender,
                'address' => $patient ? $patient->getRawOriginal('address') : null,
                'age' => $dob ? \Carbon\Carbon::parse($dob)->age : null,
                'token' => optional($token)->code,
            ],
            'profile' => $profile,
            'insurers' => Insurer::where('active', true)->orWhere('id', optional($bill)->insurer_id)->orderBy('name')->get(['id', 'name']),
            'can_discount' => $this->mayDiscount(),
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

    /** Cash or insurance, the direct discount and the card details. */
    public function terms(Request $request, $id)
    {
        $data = $request->validate([
            'mode' => 'required|in:cash,insurance',
            'discount_percent' => 'nullable|numeric|min:0|max:100',
            'discount_reason' => 'nullable|string|max:150',
            'insurer_id' => 'required_if:mode,insurance|nullable|exists:insurers,id',
            'policy_no' => 'nullable|string|max:60',
            'certificate_no' => 'nullable|string|max:60',
            'employee_no' => 'nullable|string|max:60',
            'class_name' => 'nullable|string|max:60',
            'approval_no' => 'nullable|string|max:60',
            'id_card' => 'nullable|string|max:60',
            'nationality' => 'nullable|string|max:60',
        ]);

        return DB::transaction(function () use ($data, $id) {
            ScanRequests::withTrashed()->whereKey($id)->lockForUpdate()->first();
            $scan = $this->bill((int) $id);
            $bill = Bill::firstOrNew(['scan_request_id' => $scan->id]);
            abort_if($bill->claim_id, 422, 'This invoice is on an insurance claim. Remove the claim first.');

            $discount = round((float) ($data['discount_percent'] ?? 0), 2);
            if ($discount !== round((float) $bill->discount_percent, 2)) {
                abort_unless($this->mayDiscount(), 403, 'You do not have permission to give discounts.');
                $bill->discount_by = Auth::user()->id;
            }

            // the same company keeps the terms it was invoiced with
            if ($data['mode'] === 'cash') {
                $data['insurer_id'] = null;
                $bill->rules = null;
            } elseif ((int) $bill->insurer_id !== (int) $data['insurer_id'] || !$bill->rules) {
                $bill->rules = Insurer::findOrFail($data['insurer_id'])->rules();
            }
            $bill->fill(array_merge($data, ['discount_percent' => $discount]));

            $figures = Invoicing::compute(self::price($scan), $bill, (float) Invoicing::profile()['vat_percent']);
            $paid = round(Payment::where('scan_request_id', $scan->id)->sum('amount'), 3);
            abort_if($paid > $figures['patient_total'], 422, 'The patient already paid ' . $paid . ', more than the new patient amount of ' . $figures['patient_total'] . '. Void a payment first.');

            $bill->save();
            return response()->json(['success' => true, 'message' => 'Invoice updated.', 'bill' => $this->detail($scan)]);
        });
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
            $row = $this->row($scan, Payment::where('scan_request_id', $scan->id)->get(), Bill::where('scan_request_id', $scan->id)->first(), (float) Invoicing::profile()['vat_percent']);
            abort_if($row['status'] === 'cancelled', 422, 'This request is cancelled.');
            abort_if(round($data['amount'], 3) > $row['balance'], 422, 'The amount is more than the balance of ' . $row['balance'] . '.');

            // the invoice number is fixed once money is taken
            Bill::firstOrCreate(['scan_request_id' => $scan->id]);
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

    /** The invoice header (Administration > Settings). */
    public function profile()
    {
        return response()->json(['success' => true, 'profile' => Invoicing::profile()]);
    }

    public function saveProfile(Request $request)
    {
        abort_unless(Auth::user()->hasAnyRole(['SUPER_ADMIN', 'DEVELOPER']), 403, 'Not allowed.');
        $rules = array_fill_keys(array_keys(Invoicing::PROFILE), 'nullable|string|max:200');
        $rules['name_en'] = 'required|string|max:200';
        $rules['vat_percent'] = 'required|numeric|min:0|max:100';
        $data = $request->validate($rules);
        AppSetting::write('invoice_profile', json_encode(array_map(fn ($v) => $v ?? '', $data), JSON_UNESCAPED_UNICODE));
        return $this->profile();
    }
}
