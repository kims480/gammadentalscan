<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Notifications;
use App\Models\Offer;
use App\Models\Patient;
use App\Models\ServicePackage;
use App\Models\Services;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Admin > Content & growth: services with prices, and offers. */
class ContentController extends Controller
{
    public function __construct()
    {
        $this->middleware('role:SUPER_ADMIN|DEVELOPER|ADMIN');
    }

    /* ---------------------------------------------------------------- services */

    public function services()
    {
        return response()->json([
            'success' => true,
            'currency' => AppSetting::read('currency', 'EGP'),
            'services' => Services::orderBy('sort')->orderBy('name')->get(),
        ]);
    }

    public function saveService(Request $request, $id = null)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'name_ar' => 'nullable|string|max:150',
            'category' => 'nullable|string|max:60',
            'description' => 'nullable|string|max:1000',
            'description_ar' => 'nullable|string|max:1000',
            'price' => 'nullable|numeric|min:0|max:9999999',
            'available' => 'boolean',
            'on_website' => 'boolean',
            'show_price' => 'boolean',
            'sort' => 'nullable|integer|min:0|max:10000',
        ]);
        $data['sort'] = $data['sort'] ?? 0;
        $service = $id ? Services::findOrFail($id) : new Services();
        $service->fill($data)->save();
        return response()->json(['success' => true, 'message' => 'Service saved.', 'service' => $service], $id ? 200 : 201);
    }

    /** One price for many services at once (one request, so the API rate limit does not cut it short). */
    public function savePrices(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'integer',
            'price' => 'required|numeric|min:0|max:9999999',
        ]);
        $changed = Services::whereIn('id', $data['ids'])->update(['price' => $data['price']]);
        return response()->json(['success' => true, 'changed' => $changed]);
    }

    public function deleteService($id)
    {
        Services::findOrFail($id)->delete();
        return response()->json(['success' => true, 'message' => 'Service deleted.']);
    }

    /* ---------------------------------------------------------------- packages */

    public function packages()
    {
        return response()->json([
            'success' => true,
            'currency' => AppSetting::read('currency', 'EGP'),
            'packages' => ServicePackage::orderByDesc('active')->orderBy('name')->get(),
            // only services that are on the request form can be recognised in a request
            'services' => Services::whereNotNull('code')->where('code', '!=', 'cbct.tooth')->where('available', true)
                ->orderBy('sort')->orderBy('name')->get(['id', 'code', 'name', 'name_ar', 'category', 'price']),
        ]);
    }

    public function savePackage(Request $request, $id = null)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'name_ar' => 'nullable|string|max:150',
            'price' => 'required|numeric|min:0|max:9999999',
            'active' => 'boolean',
            'allow_offers' => 'boolean',
            'items' => 'required|array|min:1|max:60',
            'items.*.code' => 'required|string|max:60|distinct',
            'items.*.min' => 'nullable|integer|min:1|max:32',
            'items.*.max' => 'nullable|integer|min:1|max:32',
        ]);
        $any = ServicePackage::ANY_TEETH;
        $items = [];
        foreach ($data['items'] as $i) {
            if ($i['code'] !== $any) {
                $items[] = ['code' => $i['code']];
                continue;
            }
            $min = (int) ($i['min'] ?? 1);
            $max = isset($i['max']) ? (int) $i['max'] : null;
            abort_if($max && $max < $min, 422, 'The highest number of teeth is lower than the lowest.');
            $items[] = ['code' => $any, 'min' => $min, 'max' => $max];
        }
        usort($items, fn ($a, $b) => strcmp($a['code'], $b['code']));
        $codes = array_column($items, 'code');

        $unknown = array_diff($codes, [$any], Services::whereIn('code', $codes)->pluck('code')->all());
        abort_if($unknown, 422, 'These services no longer exist: ' . implode(', ', $unknown) . '.');
        abort_if(count($items) === 1 && ($codes[0] !== $any || $items[0]['min'] < 2), 422, 'A package needs at least two services.');
        $this->refuseOverlap($codes);
        foreach (ServicePackage::where('id', '!=', (int) $id)->get() as $other) {
            abort_if($other->items == $items, 422, 'The package "' . $other->name . '" already has exactly these services.');
        }

        $package = $id ? ServicePackage::findOrFail($id) : new ServicePackage(['created_by' => Auth::user()->id]);
        $package->fill(['items' => $items] + $data)->save();
        return response()->json(['success' => true, 'message' => 'Package saved.', 'package' => $package], $id ? 200 : 201);
    }

    /** Combinations that no request can contain, so the package would never be found. */
    private function refuseOverlap(array $codes): void
    {
        $tmj = array_filter($codes, fn ($c) => strpos($c, 'tmj.') === 0);
        abort_if(count($tmj) > 1, 422, 'Choose one TMJ view only. "Both" already covers right and left.');
        $cbct = array_filter($codes, fn ($c) => strpos($c, 'cbct.') === 0);
        abort_if(in_array('cbct.full', $codes, true) && count($cbct) > 1, 422, 'Full mouth already includes every tooth and quadrant.');
        foreach (['UR', 'UL', 'LR', 'LL'] as $q) {
            abort_if(in_array("cbct.$q", $codes, true) && preg_grep("/^cbct\.tooth\.$q/", $codes), 422, 'A quadrant already includes its own teeth.');
        }
    }

    public function deletePackage($id)
    {
        ServicePackage::findOrFail($id)->delete();
        return response()->json(['success' => true, 'message' => 'Package deleted.']);
    }

    public function saveCurrency(Request $request)
    {
        $data = $request->validate(['currency' => 'required|string|max:8']);
        AppSetting::write('currency', $data['currency']);
        return response()->json(['success' => true]);
    }

    /* ------------------------------------------------------------------ offers */

    public function offers()
    {
        return response()->json([
            'success' => true,
            'offers' => Offer::orderByDesc('starts_on')->orderByDesc('id')->get(),
            'doctors' => User::role('DOCTOR')->orderBy('name')->get(['users.id', 'name', 'email']),
            'patients' => Patient::orderBy('name_ar')->limit(2000)->get(['id', 'name_ar', 'name_en']),
            'categories' => Services::whereNotNull('category')->where('category', '!=', '')->distinct()->orderBy('category')->pluck('category'),
        ]);
    }

    public function saveOffer(Request $request, $id = null)
    {
        $data = $request->validate([
            'title' => 'required|string|max:150',
            'title_ar' => 'nullable|string|max:150',
            'description' => 'nullable|string|max:1000',
            'description_ar' => 'nullable|string|max:1000',
            'discount' => 'nullable|integer|min:1|max:100',
            'starts_on' => 'required|date',
            'ends_on' => 'required|date|after_or_equal:starts_on',
            'audience' => 'required|in:all,doctors,patients,selected',
            'doctor_ids' => 'nullable|array',
            'patient_ids' => 'nullable|array',
            'patient_ids.*' => 'string|exists:patients,id',
            'categories' => 'nullable|array',
            'categories.*' => 'string|max:60',
            'doctor_ids.*' => 'integer|exists:users,id',
            'on_website' => 'boolean',
        ]);
        // only offers meant for everyone can appear on the public website
        if ($data['audience'] !== 'all') $data['on_website'] = false;
        if ($data['audience'] !== 'selected') {
            $data['doctor_ids'] = $data['patient_ids'] = null;
        } else {
            abort_if(empty($data['doctor_ids']) && empty($data['patient_ids']), 422, 'Choose at least one doctor or patient.');
        }
        $offer = $id ? Offer::findOrFail($id) : new Offer(['created_by' => Auth::user()->id]);
        $offer->fill($data)->save();
        return response()->json(['success' => true, 'message' => 'Offer saved.', 'offer' => $offer], $id ? 200 : 201);
    }

    public function deleteOffer($id)
    {
        Offer::findOrFail($id)->delete();
        return response()->json(['success' => true, 'message' => 'Offer deleted.']);
    }

    /** Sends the offer to its audience as an in-app notification. */
    public function announceOffer($id)
    {
        $offer = Offer::findOrFail($id);
        if ($offer->audience === 'selected') $users = User::whereIn('id', $offer->doctor_ids ?: [])->where('active', 1)->get();
        elseif ($offer->audience === 'doctors') $users = User::role('DOCTOR')->where('active', 1)->get();
        elseif ($offer->audience === 'patients') $users = collect(); // patients have no accounts
        else $users = User::where('active', 1)->get();

        $body = trim(($offer->discount ? $offer->discount . '% off. ' : '') . ($offer->description ?: ''))
            . ' Valid ' . $offer->starts_on->format('d M') . ' - ' . $offer->ends_on->format('d M Y') . '.';
        foreach ($users as $u) {
            Notifications::create([
                'name' => 'Offer: ' . $offer->title,
                'details' => mb_substr(trim($body), 0, 250),
                'user_id' => $u->id,
                'more_details' => ['type' => 'offer', 'offer_id' => $offer->id],
            ]);
        }
        $offer->notified_at = now();
        $offer->save();
        $message = $users->count() ? 'Sent to ' . $users->count() . ' people.' : 'Patients have no accounts, so there is nobody to notify here. The discount still applies to their requests.';
        return response()->json(['success' => true, 'message' => $message]);
    }
}
