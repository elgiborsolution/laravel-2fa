<?php

namespace ESolution\Laravel2FA\Http\Controllers;

use Dedoc\Scramble\Attributes\BodyParameter;
use ElgiborSolution\Support\Http\ApiResponse;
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

    /**
     * Start (or re-enroll) TOTP: returns a new secret and otpauth URI.
     *
     * The new secret is only staged; the current one stays active until `/2fa/confirm-totp` succeeds.
     */
    #[BodyParameter('code', 'Current 2FA code; required (and must be valid) while 2FA is enabled.', type: 'string')]
    public function initTotp(Request $request)
    {
        $userId = $request->user()->getKey();
        // Re-enrolling replaces (and disables) the current secret, so it needs a valid code.
        $this->requireCurrentCode($request, $userId);
        $totp = $this->service->initTotp($userId, $request->get('label'));

        return ApiResponse::enabled() ? ApiResponse::success($totp) : response()->json($totp);
    }

    /**
     * Enable the staged TOTP secret with a code from the authenticator app.
     */
    public function confirmTotp(Request $request)
    {
        $request->validate(['code' => 'required|string']);
        $userId = $request->user()->getKey();
        $ok = $this->service->confirmTotp($userId, $request->get('code'));
        return ApiResponse::enabled() ? ApiResponse::success(['success' => $ok]) : response()->json(['success' => $ok]);
    }

    /**
     * Disable 2FA for the authenticated user.
     */
    #[BodyParameter('code', 'Current 2FA code; required (and must be valid) while 2FA is enabled.', type: 'string')]
    public function disable(Request $request)
    {
        $userId = $request->user()->getKey();
        $this->requireCurrentCode($request, $userId);
        $this->service->disable($userId);

        return ApiResponse::enabled() ? ApiResponse::success(['success' => true]) : response()->json(['success' => true]);
    }

    /**
     * Create a one-time code and send it to the user's own email/phone on file.
     *
     * The destination comes from the user attribute in `config('2fa.destinations')`; a destination in the request is ignored.
     */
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
        return ApiResponse::enabled() ? ApiResponse::success($res) : response()->json($res);
    }

    /**
     * Validate a code (TOTP or self-generated).
     *
     * `purpose` must match the one used in `/2fa/create`.
     */
    public function validateCode(Request $request)
    {
        $request->validate(['code' => 'required|string', 'purpose' => 'nullable|string']);
        $userId = $request->user()->getKey();
        $ok = $this->service->validate($userId, $request->get('code'), $request->get('purpose'));
        return ApiResponse::enabled() ? ApiResponse::success(['success' => $ok]) : response()->json(['success' => $ok]);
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
