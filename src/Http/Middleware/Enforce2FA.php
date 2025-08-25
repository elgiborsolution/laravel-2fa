<?php

namespace ESolution\Laravel2FA\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use ESolution\Laravel2FA\Models\TwoFASetting;

class Enforce2FA
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user) {
            $setting = TwoFASetting::where('user_id', (string)$user->getKey())->first();
            if ($setting && $setting->enabled && $setting->locked_until && now()->lessThan($setting->locked_until)) {
                abort(423, 'Account temporarily locked due to failed 2FA attempts.');
            }
        }
        return $next($request);
    }
}
