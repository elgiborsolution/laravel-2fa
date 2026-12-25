<?php

namespace ESolution\Laravel2FA\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use ESolution\Laravel2FA\Services\TwoFAService;

class TwoFAController extends Controller
{
    protected TwoFAService $service;

    public function __construct(TwoFAService $service)
    {
        $this->service = $service;
    }

    // Start TOTP (returns secret + otpauth uri)
    public function initTotp(Request $request)
    {
        $userId = $request->user()->getKey();
        // Re-enrolling replaces (and disables) the current secret, so it needs a valid code.
        $this->requireCurrentCode($request, $userId);
        return response()->json($this->service->initTotp($userId, $request->get('label')));
    }

    // Confirm TOTP with a code to enable
    public function confirmTotp(Request $request)
    {
        $request->validate(['code' => 'required|string']);
        $userId = $request->user()->getKey();
        $ok = $this->service->confirmTotp($userId, $request->get('code'));
        return response()->json(['success' => $ok]);
    }

    // Disable any 2FA
    public function disable(Request $request)
    {
        $userId = $request->user()->getKey();
        $this->requireCurrentCode($request, $userId);
        $this->service->disable($userId);
        return response()->json(['success' => true]);
    }

    // Create self-generated code and send it to the user's own address/number
    public function createCode(Request $request)
    {
        $request->validate([
            'channel' => 'required|in:email,sms,whatsapp',
            'purpose' => 'nullable|string'
        ]);
        $user = $request->user();
        $channel = $request->get('channel');

        // Never send to a caller-supplied destination: whoever holds only the
        // password could otherwise receive the code themselves.
        $attribute = config("2fa.destinations.$channel");
        $destination = $attribute ? $user->{$attribute} : null;
        if (! is_string($destination) || $destination === '') {
            throw ValidationException::withMessages(['channel' => "No {$channel} destination on file for this account."]);
        }

        $res = $this->service->createSelfGenerated($user->getKey(), $channel, $destination, $request->get('purpose'));
        return response()->json($res);
    }

    // Validate any code (TOTP or self-generated)
    public function validateCode(Request $request)
    {
        $request->validate(['code' => 'required|string', 'purpose' => 'nullable|string']);
        $userId = $request->user()->getKey();
        $ok = $this->service->validate($userId, $request->get('code'), $request->get('purpose'));
        return response()->json(['success' => $ok]);
    }

    protected function requireCurrentCode(Request $request, $userId): void
    {
        if (! $this->service->isEnabled($userId)) {
            return;
        }
        $request->validate(['code' => 'required|string']);
        if (! $this->service->validate($userId, $request->get('code'))) {
            throw ValidationException::withMessages(['code' => 'Invalid 2FA code.']);
        }
    }
}
