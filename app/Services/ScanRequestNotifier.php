<?php

namespace App\Services;

use App\Jobs\SendNotifyDoctorsMail;
use App\Jobs\SendNotifyPatientsMail;
use App\Jobs\SendUpdateRequestMail;
use App\Models\Notifications;
use App\Models\ScanRequests;
use App\Models\User;
use App\Support\PatientName;
use Illuminate\Support\Facades\Log;

/**
 * Creates in-app notifications and queues e-mails for scan request events.
 * Never throws: failures are logged only.
 */
class ScanRequestNotifier
{
    const ADMIN_ROLES = ['ADMIN', 'SUPER_ADMIN', 'DEVELOPER'];

    public static function newRequest(ScanRequests $sr, $actor = null)
    {
        self::notify($sr, $actor, 'new');
    }

    public static function statusChanged(ScanRequests $sr, $actor = null)
    {
        self::notify($sr, $actor, 'status');
    }

    protected static function notify(ScanRequests $sr, $actor, $event)
    {
        try {
            $sr = ScanRequests::with(['patient', 'user'])->find($sr->id);
            if (!$sr) return;
            $doctorUser = $sr->user;
            $doctorRow = $doctorUser ? $doctorUser->doctors()->first() : null;
            $patient = $sr->patient;
            $actorId = $actor ? $actor->id : null;

            $statusText = is_object($sr->status) ? $sr->status->text : '';
            $patientName = $patient ? $patient->display_name : '-';
            $doctorName = $doctorUser ? $doctorUser->name : '-';
            $label = PatientName::withRequest($sr->rq_num, $patient ? $patientName : null);
            $base = rtrim(config('app.url'), '/');
            $data = [
                'event' => $event,
                'rqNum' => $sr->rq_num,
                'requestLabel' => $label,
                'requestId' => $sr->id,
                'status' => $statusText,
                'patientName' => $patientName,
                'doctorName' => $doctorName,
                'url' => $base . '/dashboard/admin/request/' . $sr->id,
            ];

            if ($event === 'new') {
                $title = 'New scan request ' . $label;
                $body = "Patient: $patientName - Doctor: $doctorName";
                $type = 'new_request';
            } else {
                $title = 'Request ' . $label . ': ' . $statusText;
                $body = "The request for $patientName is now $statusText";
                $type = 'status_change';
            }
            $more = [
                'type' => $type,
                'request_id' => $sr->id,
                'rq_num' => $sr->rq_num,
                'patient' => $patient ? $patientName : null,
                'status' => $statusText,
                'link' => '/admin/request/' . $sr->id,
            ];

            // admin team receives new requests and cancellations
            $admins = collect();
            if ($event === 'new' || $statusText === 'Canceled') {
                $admins = User::role(self::ADMIN_ROLES)->where('active', 1)->get();
            }

            // in-app: doctor + admins, never the actor
            $inApp = collect();
            if ($doctorUser && !$doctorUser->trashed() && (!$doctorRow || $doctorRow->interstedToRecvNot)) $inApp->push($doctorUser);
            $inApp = $inApp->merge($admins)->unique('id')->reject(function ($u) use ($actorId) {
                return $u->id == $actorId;
            });
            foreach ($inApp as $u) {
                try {
                    Notifications::create([
                        'name' => mb_substr($title, 0, 250),
                        'details' => mb_substr($body, 0, 250),
                        'user_id' => $u->id,
                        'more_details' => $more,
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('In-app notification failed: ' . $e->getMessage());
                }
            }

            if (! self::mailConfigured()) {
                Log::info('Scan request e-mails skipped: no real SMTP server is configured (set MAIL_HOST in .env).');
                return;
            }

            // e-mail: doctor
            if ($doctorUser && $doctorUser->email && !$doctorUser->trashed() && !str_ends_with($doctorUser->email, '@no-login.invalid') && $doctorUser->id != $actorId
                && (!$doctorRow || $doctorRow->interstedToRecvMails)) {
                SendNotifyDoctorsMail::dispatch($doctorUser->email, $doctorName, $data)->afterResponse();
            }
            // e-mail: patient
            if ($patient && $patient->email) {
                SendNotifyPatientsMail::dispatch($patient->email, $patientName, $data)->afterResponse();
            }
            // e-mail: admin team
            foreach ($admins as $a) {
                if ($a->email && $a->id != $actorId && (!$doctorUser || $a->id != $doctorUser->id)) {
                    SendUpdateRequestMail::dispatch($a->email, $a->name, $data)->afterResponse();
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Scan request notification failed: ' . $e->getMessage());
        }
    }

    /**
     * True when outgoing mail can actually be delivered. The placeholder hosts below ship in the
     * sample .env and would only make every request wait for a failed SMTP connection.
     */
    protected static function mailConfigured(): bool
    {
        $mailer = config('mail.default');
        if (in_array($mailer, ['log', 'array', 'failover'], true)) {
            return true;
        }
        $host = strtolower((string) config('mail.mailers.smtp.host'));
        return $mailer !== 'smtp' || ! in_array($host, ['', 'localhost', 'localhost.org', '127.0.0.1', 'smtp.mailgun.org'], true);
    }
}
