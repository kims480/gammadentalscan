<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ScanRequests;
use App\Services\Pricing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Prices are visible only with the "view prices" permission. */
class PricingController extends Controller
{
    private function isStaff(): bool
    {
        return Auth::user()->hasAnyRole(['SUPER_ADMIN', 'DEVELOPER', 'ADMIN', 'CASHIER']);
    }

    private function mustSeePrices(): void
    {
        abort_unless(Pricing::allowed(Auth::user()), 403, 'You do not have permission to see prices.');
    }

    private function scan(int $id): ScanRequests
    {
        $this->mustSeePrices();
        $scan = ScanRequests::findOrFail($id);
        abort_unless($this->isStaff() || (int) $scan->getRawOriginal('refered_by') === (int) Auth::user()->id, 403, 'Not allowed.');
        return $scan;
    }

    public function access()
    {
        return response()->json(['success' => true, 'view' => Pricing::allowed(Auth::user())]);
    }

    /** Live price while the new request form is being filled in. */
    public function quote(Request $request)
    {
        $this->mustSeePrices();
        // doctors are always priced as themselves
        $doctor = $this->isStaff() ? ((int) $request->input('doctor') ?: Auth::user()->id) : Auth::user()->id;
        $quote = Pricing::quote(
            [
                'purpose' => $request->input('purposesFinal'), 'two_d' => $request->input('twoDImaging'), 'three_d' => $request->input('threeDImaging'),
                'photography' => $request->input('Photography'), 'printing' => $request->input('ThreeDPrinting'), 'delivery' => $request->input('requiredPhoto'),
            ],
            $doctor,
            $request->filled('patient') ? (string) (is_array($request->input('patient')) ? ($request->input('patient.id') ?? '') : $request->input('patient')) : null,
            now(config('app.clinic_timezone'))->toDateString()
        );
        return response()->json(['success' => true, 'price' => $quote]);
    }

    /** The saved price of a request, or an estimate from today's price list. */
    public function show($id)
    {
        $scan = $this->scan((int) $id);
        $saved = json_decode((string) $scan->getRawOriginal('pricing'), true);
        return response()->json([
            'success' => true,
            'saved' => (bool) $saved,
            'can_save' => $this->isStaff(),
            'price' => $saved ?: Pricing::forRequest($scan),
        ]);
    }

    private function notClaimed(int $requestId): void
    {
        abort_if(\App\Models\Bill::where('scan_request_id', $requestId)->whereNotNull('claim_id')->exists(), 422, 'This invoice is on an insurance claim. Remove the claim first.');
    }

    public function store($id)
    {
        $scan = $this->scan((int) $id);
        abort_unless($this->isStaff(), 403, 'Not allowed.');
        $this->notClaimed($scan->id);
        return response()->json(['success' => true, 'saved' => true, 'price' => Pricing::save($scan, Auth::user()), 'message' => 'Price saved on the request.']);
    }

    public function destroy($id)
    {
        $scan = $this->scan((int) $id);
        abort_unless($this->isStaff(), 403, 'Not allowed.');
        $this->notClaimed($scan->id);
        abort_if(\App\Models\Payment::where('scan_request_id', $scan->id)->exists(), 422, 'Payments are recorded on this bill. Void them first.');
        ScanRequests::whereKey($scan->id)->update(['pricing' => null]);
        return response()->json(['success' => true, 'saved' => false, 'price' => Pricing::forRequest($scan)]);
    }
}
