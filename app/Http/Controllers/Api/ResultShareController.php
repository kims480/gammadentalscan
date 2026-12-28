<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\Rating;
use App\Models\ScanRequests;
use App\Models\ScanResults;
use App\Models\User;
use App\Services\Loyalty;
use App\Services\Messaging;
use App\Support\PatientName;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

/**
 * Share result files by email, WhatsApp or SMS. The recipient gets one expiring, signed page listing the
 * chosen files; the file links on it are created fresh on each visit, so the bucket/folders stay private.
 * Each channel is sent by the server when set up under Admin > Integrations, otherwise it opens the sender's app.
 */
class ResultShareController extends Controller
{
    const DAYS = 7;

    private function requestFor(int $id): ScanRequests
    {
        $scan = ScanRequests::findOrFail($id);
        $user = Auth::user();
        $staff = $user->hasAnyRole(['SUPER_ADMIN', 'DEVELOPER', 'ADMIN']);
        abort_unless($staff || ($user->hasRole('DOCTOR') && (int) $scan->getRawOriginal('refered_by') === (int) $user->id), 403, 'Not allowed.');
        return $scan;
    }

    /** Who the files can be sent to. */
    public function info(Request $request)
    {
        $scan = $this->requestFor((int) $request->query('request_id'));
        $patient = Patient::find($scan->getRawOriginal('patient_id'));
        $doctor = User::find($scan->getRawOriginal('refered_by'));
        $person = function ($label, $name, $email, $phone, $whatsapp) {
            return ['label' => $label, 'name' => $name, 'email' => $email ?: '', 'phone' => $phone ?: '', 'whatsapp' => $whatsapp ?: ($phone ?: '')];
        };
        $people = [];
        if ($patient) $people[] = $person('Patient', $patient->display_name, $patient->email, $patient->telephone, $patient->whatsapp);
        if ($doctor && $doctor->id !== Auth::user()->id) $people[] = $person('Doctor', $doctor->name, $doctor->email, $doctor->phone, $doctor->whatsapp);
        $direct = ['email' => (bool) Messaging::ready('email'), 'whatsapp' => (bool) Messaging::ready('whatsapp'), 'sms' => (bool) Messaging::ready('sms')];
        return response()->json(['success' => true, 'people' => $people, 'direct' => $direct, 'days' => self::DAYS]);
    }

    public function share(Request $request)
    {
        $data = $request->validate([
            'request_id' => 'required|integer',
            'file_ids' => 'required|array|min:1|max:50',
            'file_ids.*' => 'integer',
            'channels' => 'required|array|min:1',
            'channels.*' => 'in:email,whatsapp,sms',
            'email' => 'nullable|email|max:190',
            'phone' => 'nullable|string|max:30',
            'message' => 'nullable|string|max:500',
        ]);
        $scan = $this->requestFor((int) $data['request_id']);
        $channels = array_values(array_unique($data['channels']));
        $ids = ScanResults::where('request_id', $scan->id)->whereIn('id', $data['file_ids'])->pluck('id')->all();
        abort_if(!$ids, 422, 'Choose at least one file of this request.');
        abort_if(in_array('email', $channels, true) && empty($data['email']), 422, 'Enter the email address.');
        $digits = preg_replace('/^00/', '', preg_replace('/\D+/', '', (string) ($data['phone'] ?? '')));
        abort_if((in_array('whatsapp', $channels, true) || in_array('sms', $channels, true)) && strlen($digits) < 7, 422, 'Enter the phone number with the country code.');

        $url = URL::temporarySignedRoute('results.shared', now()->addDays(self::DAYS), ['requestId' => $scan->id, 'f' => implode(',', $ids)]);
        $label = PatientName::withRequest($scan->rq_num, optional($scan->patient)->display_name);
        $subject = 'Gamma Dental Scan - results ' . $label;
        $text = trim((string) ($data['message'] ?? ''));
        $text = ($text !== '' ? $text . "\n\n" : '')
            . 'Your scan results (' . $label . ') from Gamma Dental Scan: ' . $url . "\n"
            . 'The link works for ' . self::DAYS . ' days.';

        // send from the server where it is set up; otherwise hand back a link that opens the sender's app
        $apps = [
            'email' => 'mailto:' . ($data['email'] ?? '') . '?subject=' . rawurlencode($subject) . '&body=' . rawurlencode($text),
            'whatsapp' => 'https://wa.me/' . $digits . '?text=' . rawurlencode($text),
            'sms' => 'sms:+' . $digits . '?body=' . rawurlencode($text),
        ];
        $out = ['success' => true, 'url' => $url, 'sent' => [], 'links' => [], 'errors' => []];
        foreach ($channels as $channel) {
            if (Messaging::ready($channel)) {
                try {
                    if ($channel === 'email') Messaging::email($data['email'], $subject, $text);
                    elseif ($channel === 'whatsapp') Messaging::whatsapp($digits, $text, $url);
                    else Messaging::sms($digits, $text);
                    $out['sent'][] = $channel;
                    continue;
                } catch (\Throwable $e) {
                    Log::warning("Result share by $channel failed: " . $e->getMessage());
                    $out['errors'][$channel] = $e->getMessage();
                }
            }
            $out['links'][$channel] = $apps[$channel];
        }

        Log::info('Result files shared', ['request' => $scan->id, 'files' => $ids, 'channels' => $channels, 'by' => Auth::user()->id]);
        return response()->json($out);
    }

    /** The recipient rates the service from the shared page (signed link; one rating per request). */
    public function rate(Request $request, $requestId)
    {
        $scan = ScanRequests::findOrFail((int) $requestId);
        $data = $request->validate(['stars' => 'required|integer|min:1|max:5', 'comment' => 'nullable|string|max:500']);
        $patient = (int) $scan->getRawOriginal('patient_id');
        Rating::updateOrCreate(['request_id' => $scan->id, 'source' => 'patient'], $data + ['patient_id' => $patient, 'published' => false]);
        if ($patient) Loyalty::award(['patient_id' => $patient], $scan->id, 'rating', Loyalty::rules()['patient_rating'], 'Rated ' . $scan->rq_num);
        return redirect(URL::temporarySignedRoute('results.shared', now()->addDays(self::DAYS), ['requestId' => $scan->id, 'f' => $request->query('f'), 'thanks' => 1]));
    }

    /** Public, signed and expiring: the page the recipient opens. */
    public function page(Request $request, $requestId)
    {
        $scan = ScanRequests::findOrFail((int) $requestId);
        $ids = array_filter(array_map('intval', explode(',', (string) $request->query('f'))));
        $files = ScanResults::where('request_id', $scan->id)->whereIn('id', $ids)->get();
        return response()->view('share.results', [
            'rqNum' => $scan->rq_num,
            'patientName' => optional($scan->patient)->display_name,
            'files' => $files,
            'rating' => Rating::where('request_id', $scan->id)->where('source', 'patient')->first(),
            'rateUrl' => URL::temporarySignedRoute('results.rate', now()->addDays(self::DAYS), ['requestId' => $scan->id, 'f' => $request->query('f')]),
            'thanks' => $request->query('thanks') !== null,
        ])
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'no-store');
    }
}
