<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Messaging;
use App\Services\ScanFileStorage;
use App\Support\Integrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/** Admin > Integrations. Super admins and developers only: these are the system's keys and passwords. */
class IntegrationsController extends Controller
{
    public function __construct()
    {
        $this->middleware('role:SUPER_ADMIN|DEVELOPER');
    }

    private function payload(): array
    {
        return [
            'success' => true,
            'groups' => Integrations::describe(),
            'ready' => [
                's3' => ScanFileStorage::s3Configured(),
                'onprem' => ScanFileStorage::configured('onprem'),
                'email' => Messaging::ready('email'),
                'whatsapp' => (bool) Messaging::ready('whatsapp'),
                'sms' => (bool) Messaging::ready('sms'),
                'gdrive' => (bool) config('services.google_drive.api_key'),
            ],
        ];
    }

    public function show()
    {
        return response()->json($this->payload());
    }

    public function update(Request $request, string $group)
    {
        abort_unless(isset(Integrations::FIELDS[$group]), 404);
        $rules = array_map(fn ($f) => $f[2], Integrations::FIELDS[$group]);
        $values = Validator::make((array) $request->input('values', []), $rules)->validate();
        Integrations::save($group, $values, (array) $request->input('clear', []));
        Integrations::apply();
        Log::info('Integration settings changed', ['group' => $group, 'by' => Auth::user()->id]);
        return response()->json($this->payload() + ['message' => 'Saved.']);
    }

    public function test(Request $request, string $group)
    {
        try {
            if ($group === 's3' || $group === 'onprem') {
                [$ok, $message] = ScanFileStorage::test($group);
                return response()->json(['success' => $ok, 'message' => $message], $ok ? 200 : 422);
            }
            abort_unless(in_array($group, ['email', 'whatsapp', 'sms'], true), 404);
            abort_unless(Messaging::ready($group), 422, 'Fill in and save the settings first.');
            $data = $request->validate(['to' => $group === 'email' ? 'required|email' : 'required|string|max:30']);
            $text = 'Test message from Gamma Dental Scan.';
            if ($group === 'email') {
                Messaging::email($data['to'], 'Gamma Dental Scan - test', $text);
            } else {
                $digits = preg_replace('/^00/', '', preg_replace('/\D+/', '', $data['to']));
                $group === 'sms' ? Messaging::sms($digits, $text) : Messaging::whatsapp($digits, $text, url('/'));
            }
            return response()->json(['success' => true, 'message' => 'Test message sent to ' . $data['to'] . '.']);
        } catch (\Illuminate\Validation\ValidationException | \Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }
}
