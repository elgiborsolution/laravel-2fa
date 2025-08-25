<?php

namespace ESolution\Laravel2FA\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
        $this->service->disable($userId);
        return response()->json(['success' => true]);
    }

    // Create self-generated code and send via channel
    public function createCode(Request $request)
    {
        $request->validate([
            'channel' => 'required|in:email,sms,whatsapp',
            'destination' => 'required|string',
            'purpose' => 'nullable|string'
        ]);
        $userId = $request->user()->getKey();
        $res = $this->service->createSelfGenerated($userId, $request->get('channel'), $request->get('destination'), $request->get('purpose'));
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
}
