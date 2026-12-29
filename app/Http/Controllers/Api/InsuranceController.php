<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Bill;
use App\Models\Claim;
use App\Models\ClaimPayment;
use App\Models\Insurer;
use App\Models\ScanRequests;
use App\Models\Services;
use App\Services\Invoicing;
use App\Services\Pricing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Insurance companies, and the claims sent to each of them. */
class InsuranceController extends Controller
{
    public function __construct()
    {
        $this->middleware('role:' . BillingController::ROLES);
        $this->middleware(function ($request, $next) {
            abort_unless(Pricing::allowed(Auth::user()), 403, 'You do not have permission to see prices.');
            return $next($request);
        });
        // contracts are changed by the administrators, not at the cash desk
        $this->middleware('role:SUPER_ADMIN|DEVELOPER|ADMIN', ['only' => ['save']]);
    }

    private function today(): string
    {
        return now(config('app.clinic_timezone'))->toDateString();
    }

    /** One invoice line of a claim. */
    private function item(Bill $bill, ScanRequests $scan, float $vat): array
    {
        $f = Invoicing::compute(json_decode((string) $scan->getRawOriginal('pricing'), true) ?: [], $bill, $vat);
        return [
            'bill_id' => $bill->id,
            'request_id' => $scan->id,
            'rq_num' => trim((string) $scan->rq_num),
            'invoice_no' => Bill::invoiceNo($scan->id, $bill),
            'date' => optional($scan->created_at)->timezone(config('app.clinic_timezone'))->toDateString(),
            'patient' => $scan->patient ? $scan->patient->display_name : '',
            'policy_no' => $bill->policy_no,
            'certificate_no' => $bill->certificate_no,
            'approval_no' => $bill->approval_no,
            'gross' => $f['gross'],
            'discount' => $f['discount'],
            'patient_share' => $f['patient_total'],
            // what was claimed stays as claimed
            'amount' => $bill->claim_id ? (float) $bill->claimed_amount : $f['company_total'],
        ];
    }

    private function items($bills): \Illuminate\Support\Collection
    {
        $vat = (float) Invoicing::profile()['vat_percent'];
        $scans = ScanRequests::withTrashed()->with('patient')->whereIn('id', $bills->pluck('scan_request_id'))->get()->keyBy('id');
        return $bills->filter(fn ($b) => $scans->has($b->scan_request_id))
            ->map(fn ($b) => $this->item($b, $scans[$b->scan_request_id], $vat))->values();
    }

    /** Insured invoices of a company not yet on a claim (cancelled requests are left out). */
    private function unclaimed(int $insurerId): \Illuminate\Support\Collection
    {
        $bills = Bill::where('insurer_id', $insurerId)->where('mode', 'insurance')->whereNull('claim_id')->orderBy('id')->get();
        $live = ScanRequests::whereIn('id', $bills->pluck('scan_request_id'))->whereNotNull('pricing')
            ->whereNotIn('status', BillingController::CANCELLED)->pluck('id');
        return $this->items($bills->whereIn('scan_request_id', $live->all()))->where('amount', '>', 0)->values();
    }

    private function claimRow(Claim $claim): array
    {
        $total = round((float) $claim->bills()->sum('claimed_amount'), 3);
        $paid = round((float) $claim->payments()->sum('amount'), 3);
        $balance = round($total - $paid - $claim->rejected_amount, 3);
        $status = $claim->status === 'draft' ? 'draft' : ($balance <= 0 ? 'settled' : ($paid > 0 ? 'partial' : 'submitted'));
        return [
            'id' => $claim->id, 'claim_no' => $claim->claim_no, 'status' => $status,
            'created' => optional($claim->created_at)->toDateString(), 'submitted_on' => $claim->submitted_on ? substr($claim->submitted_on, 0, 10) : null,
            'count' => $claim->bills()->count(), 'total' => $total, 'paid' => $paid,
            'rejected' => $claim->rejected_amount, 'balance' => max($balance, 0), 'note' => $claim->note,
        ];
    }

    private function figures(Insurer $insurer): array
    {
        $claims = Claim::where('insurer_id', $insurer->id)->get()->map(fn ($c) => $this->claimRow($c));
        $sent = $claims->where('status', '!=', 'draft');
        $unclaimed = $this->unclaimed($insurer->id);
        return [
            'unclaimed' => round($unclaimed->sum('amount') + $claims->where('status', 'draft')->sum('total'), 3),
            'claimed' => round($sent->sum('total'), 3),
            'received' => round($sent->sum('paid'), 3),
            'rejected' => round($sent->sum('rejected'), 3),
            'outstanding' => round($sent->sum('balance'), 3),
        ];
    }

    public function index()
    {
        return response()->json([
            'success' => true,
            'currency' => AppSetting::read('currency', 'EGP'),
            'can_manage' => Auth::user()->hasAnyRole(['SUPER_ADMIN', 'DEVELOPER', 'ADMIN']),
            'categories' => Services::whereNotNull('category')->where('category', '!=', '')->distinct()->orderBy('category')->pluck('category')->push(\App\Services\Pricing::PACKAGES),
            'insurers' => Insurer::orderBy('name')->get()->map(fn ($i) => $i->toArray() + ['figures' => $this->figures($i)]),
        ]);
    }

    public function save(Request $request, $id = null)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'name_ar' => 'nullable|string|max:150',
            'vatin' => 'nullable|string|max:40',
            'address' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:150',
            'discount_percent' => 'nullable|numeric|min:0|max:100',
            'patient_type' => 'required|in:none,percent,fixed',
            'patient_value' => 'nullable|numeric|min:0|max:9999999' . ($request->input('patient_type') === 'percent' ? '|max:100' : ''),
            'patient_max' => 'nullable|numeric|min:0|max:9999999',
            'excluded_categories' => 'nullable|array',
            'excluded_categories.*' => 'string|max:60',
            'credit_days' => 'nullable|integer|min:0|max:365',
            'active' => 'boolean',
        ]);
        $data['discount_percent'] = $data['discount_percent'] ?? 0;
        $data['patient_value'] = $data['patient_type'] === 'none' ? 0 : ($data['patient_value'] ?? 0);
        $data['patient_max'] = $data['patient_type'] === 'percent' ? ($data['patient_max'] ?? null) : null;
        $data['credit_days'] = $data['credit_days'] ?? 30;

        $insurer = $id ? Insurer::findOrFail($id) : new Insurer();
        $insurer->fill($data)->save();
        return response()->json(['success' => true, 'message' => 'Company saved.', 'insurer' => $insurer], $id ? 200 : 201);
    }

    public function show($id)
    {
        $insurer = Insurer::findOrFail($id);
        return response()->json([
            'success' => true,
            'figures' => $this->figures($insurer),
            'unclaimed' => $this->unclaimed($insurer->id),
            'claims' => Claim::where('insurer_id', $insurer->id)->orderByDesc('id')->get()->map(fn ($c) => $this->claimRow($c)),
        ]);
    }

    public function createClaim(Request $request, $id)
    {
        $data = $request->validate(['bill_ids' => 'required|array|min:1|max:500', 'bill_ids.*' => 'integer']);
        $insurer = Insurer::findOrFail($id);

        return DB::transaction(function () use ($insurer, $data) {
            Insurer::whereKey($insurer->id)->lockForUpdate()->first();
            $items = $this->unclaimed($insurer->id)->whereIn('bill_id', $data['bill_ids']);
            abort_unless($items->count() === count(array_unique($data['bill_ids'])), 422, 'Some invoices can no longer be claimed. Reload and try again.');

            $claim = Claim::create(['insurer_id' => $insurer->id, 'created_by' => Auth::user()->id]);
            foreach ($items as $i) Bill::whereKey($i['bill_id'])->update(['claim_id' => $claim->id, 'claimed_amount' => $i['amount']]);
            return response()->json(['success' => true, 'message' => 'Claim ' . $claim->claim_no . ' created.', 'claim_id' => $claim->id], 201);
        });
    }

    /** The claim with its invoices and payments, for the screen and the printed claim. */
    public function claim($id)
    {
        $claim = Claim::with('insurer')->findOrFail($id);
        return response()->json([
            'success' => true,
            'currency' => AppSetting::read('currency', 'EGP'),
            'profile' => Invoicing::profile(),
            'company' => $claim->insurer->only(['name', 'name_ar', 'vatin', 'address', 'phone', 'credit_days']),
            'claim' => $this->claimRow($claim),
            'items' => $this->items($claim->bills()->orderBy('id')->get()),
            'payments' => $claim->payments()->orderBy('paid_on')->get(['id', 'amount', 'paid_on', 'reference']),
            'can_void' => Auth::user()->hasAnyRole(['SUPER_ADMIN', 'DEVELOPER']),
        ]);
    }

    public function updateClaim(Request $request, $id)
    {
        $data = $request->validate([
            'submit' => 'nullable|boolean',
            'rejected_amount' => 'nullable|numeric|min:0|max:9999999',
            'note' => 'nullable|string|max:255',
        ]);
        $claim = Claim::findOrFail($id);
        $row = $this->claimRow($claim);

        if (!empty($data['submit']) && $claim->status === 'draft') {
            $claim->status = 'submitted';
            $claim->submitted_on = $this->today();
        }
        if (array_key_exists('rejected_amount', $data)) {
            abort_if($claim->status === 'draft', 422, 'Submit the claim before recording a rejection.');
            abort_if(round($data['rejected_amount'] + $row['paid'], 3) > $row['total'], 422, 'Rejected and received together are more than the claim.');
            $claim->rejected_amount = $data['rejected_amount'] ?? 0;
        }
        if (array_key_exists('note', $data)) $claim->note = $data['note'];
        $claim->save();
        return $this->claim($claim->id);
    }

    /** Only a draft can be taken apart; its invoices become claimable again. */
    public function deleteClaim($id)
    {
        $claim = Claim::findOrFail($id);
        abort_unless($claim->status === 'draft', 422, 'A submitted claim cannot be removed.');
        Bill::where('claim_id', $claim->id)->update(['claim_id' => null, 'claimed_amount' => null]);
        $claim->delete();
        return response()->json(['success' => true, 'message' => 'Draft claim removed.']);
    }

    public function receive(Request $request, $id)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|gt:0|max:9999999',
            'paid_on' => 'nullable|date|before_or_equal:' . $this->today(),
            'reference' => 'nullable|string|max:100',
        ]);

        return DB::transaction(function () use ($data, $id) {
            $claim = Claim::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_if($claim->status === 'draft', 422, 'Submit the claim first.');
            $row = $this->claimRow($claim);
            abort_if(round($data['amount'], 3) > $row['balance'], 422, 'The amount is more than the balance of ' . $row['balance'] . '.');
            ClaimPayment::create(['claim_id' => $claim->id, 'created_by' => Auth::user()->id, 'paid_on' => $data['paid_on'] ?? $this->today()] + $data);
            return $this->claim($claim->id);
        });
    }

    public function voidReceipt($paymentId)
    {
        abort_unless(Auth::user()->hasAnyRole(['SUPER_ADMIN', 'DEVELOPER']), 403, 'Only an owner can void a payment.');
        $payment = ClaimPayment::findOrFail($paymentId);
        $payment->delete();
        return $this->claim($payment->claim_id);
    }
}
