<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/** Server-side sending of email, WhatsApp (Meta Cloud API) and SMS, when an administrator configured them. */
class Messaging
{
    public static function ready(string $channel): bool
    {
        if ($channel === 'email') {
            if (in_array(config('mail.default'), ['log', 'array'], true)) return false;
            return !in_array((string) config('mail.mailers.smtp.host'), ['', 'localhost.org', 'smtp.mailtrap.io', 'mailhog'], true);
        }
        if ($channel === 'whatsapp') {
            return (string) config('services.whatsapp.enabled') === '1'
                && config('services.whatsapp.phone_number_id') && config('services.whatsapp.token');
        }
        if ($channel === 'sms') {
            $p = config('services.sms.provider');
            if ($p === 'twilio') return config('services.sms.twilio_sid') && config('services.sms.twilio_token') && config('services.sms.twilio_from');
            return $p === 'http' && (bool) config('services.sms.http_url');
        }
        return false;
    }

    public static function email(string $to, string $subject, string $text): void
    {
        Mail::raw($text, function ($m) use ($to, $subject) {
            $m->to($to)->subject($subject);
        });
    }

    /** $digits: international number without "+". With an approved template, its one body variable gets $link. */
    public static function whatsapp(string $digits, string $text, string $link): void
    {
        $body = ['messaging_product' => 'whatsapp', 'to' => $digits];
        $template = config('services.whatsapp.template');
        if ($template) {
            $body += ['type' => 'template', 'template' => [
                'name' => $template,
                'language' => ['code' => config('services.whatsapp.language') ?: 'en'],
                'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $link]]]],
            ]];
        } else {
            // plain text is only delivered if the person wrote to the business in the last 24 hours
            $body += ['type' => 'text', 'text' => ['body' => $text, 'preview_url' => false]];
        }
        $r = Http::withToken(config('services.whatsapp.token'))->timeout(30)
            ->post('https://graph.facebook.com/v21.0/' . config('services.whatsapp.phone_number_id') . '/messages', $body);
        if (!$r->successful()) throw new \RuntimeException('WhatsApp: ' . ($r->json('error.message') ?: 'HTTP ' . $r->status()));
    }

    public static function sms(string $digits, string $text): void
    {
        if (config('services.sms.provider') === 'twilio') {
            $sid = config('services.sms.twilio_sid');
            $r = Http::withBasicAuth($sid, config('services.sms.twilio_token'))->asForm()->timeout(30)
                ->post("https://api.twilio.com/2010-04-01/Accounts/$sid/Messages.json", ['To' => '+' . $digits, 'From' => config('services.sms.twilio_from'), 'Body' => $text]);
            if (!$r->successful()) throw new \RuntimeException('Twilio: ' . ($r->json('message') ?: 'HTTP ' . $r->status()));
            return;
        }
        // generic gateway: a URL containing {to} and {message}
        $url = str_replace(['{to}', '{message}'], [rawurlencode($digits), rawurlencode($text)], (string) config('services.sms.http_url'));
        $client = Http::timeout(30);
        if ($auth = config('services.sms.http_auth')) $client = $client->withHeaders(['Authorization' => $auth]);
        $r = $client->get($url);
        if (!$r->successful()) throw new \RuntimeException('SMS gateway answered HTTP ' . $r->status());
    }
}
