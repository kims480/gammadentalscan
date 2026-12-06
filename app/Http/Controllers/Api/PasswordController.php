<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ResetRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class PasswordController extends Controller
{
    /** Minutes a reset link stays valid. */
    private const LINK_LIFETIME_MINUTES = 60;

    /**
     * Start a password reset.
     *
     * The response is always the same neutral message: it must never reveal whether an
     * account exists, and it must NEVER contain the reset token (that only travels by e-mail).
     */
    public function forgot(Request $request)
    {
        $request->validate(['email' => 'required|email|max:255']);

        $email = strtolower(trim((string) $request->input('email')));
        $neutral = response()->json([
            'message' => 'If an account exists for this e-mail address, a reset link has been sent.',
        ], Response::HTTP_OK);

        $user = User::where('email', $email)->first();
        if (! $user || ! $user->active) {
            return $neutral;
        }

        // only the hash is stored, so a database leak does not reveal usable links
        $token = Str::random(64);
        DB::table('password_resets')->where('email', $email)->delete();
        DB::table('password_resets')->insert([
            'email' => $email,
            'token' => hash('sha256', $token),
            'created_at' => now(),
        ]);

        if (! $this->mailConfigured()) {
            Log::warning('Password reset requested but no real SMTP server is configured; link not sent.');
            return $neutral;
        }

        try {
            Mail::send('reset', ['email' => $email, 'token' => $token], function (Message $message) use ($email, $user) {
                $message->to($email, $user->name);
                $message->subject('Reset your Gamma Dental Scan password');
            });
        } catch (\Throwable $e) {
            Log::warning('Password reset e-mail failed: ' . $e->getMessage());
        }

        return $neutral;
    }

    /**
     * Finish a password reset with the token from the e-mail.
     */
    public function reset(ResetRequest $request)
    {
        $row = DB::table('password_resets')
            ->where('token', hash('sha256', (string) $request->input('token')))
            ->first();

        $expired = $row && strtotime((string) $row->created_at) < now()->subMinutes(self::LINK_LIFETIME_MINUTES)->getTimestamp();
        $user = $row && ! $expired ? User::where('email', $row->email)->first() : null;

        if (! $user) {
            if ($row) {
                DB::table('password_resets')->where('email', $row->email)->delete();
            }
            return response()->json([
                'message' => 'This reset link is invalid or has expired. Please request a new one.',
            ], Response::HTTP_NOT_FOUND);
        }

        // the User model hashes the password itself (mutator): assign the plain value
        $user->password = $request->input('password');
        $user->save();

        // single use, and sign the account out everywhere
        DB::table('password_resets')->where('email', $user->email)->delete();
        try {
            $user->tokens()->delete();
        } catch (\Throwable $e) {
            Log::warning('Could not revoke tokens after password reset: ' . $e->getMessage());
        }

        if ($this->mailConfigured()) {
            try {
                Mail::send('newpassword', [], function (Message $message) use ($user) {
                    $message->to($user->email, $user->name);
                    $message->subject('Your Gamma Dental Scan password was changed');
                });
            } catch (\Throwable $e) {
                Log::warning('Password changed e-mail failed: ' . $e->getMessage());
            }
        }

        return response()->json(['message' => 'Password reset successfully'], Response::HTTP_ACCEPTED);
    }

    /** True when outgoing mail can really be delivered (the sample .env hosts cannot). */
    private function mailConfigured(): bool
    {
        $mailer = config('mail.default');
        if (in_array($mailer, ['log', 'array', 'failover'], true)) {
            return true;
        }
        $host = strtolower((string) config('mail.mailers.smtp.host'));
        return $mailer !== 'smtp' || ! in_array($host, ['', 'localhost', 'localhost.org', '127.0.0.1', 'smtp.mailgun.org'], true);
    }
}
