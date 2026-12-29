<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Holds users on the account page until a temporary password is replaced and required 2FA is on. */
class EnsureAccountIsSecured
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user->must_change_password || ($user->mustUseTwoFactor() && ! $user->hasEnabledTwoFactorAuthentication())) {
            return redirect()->route('account.show');
        }

        return $next($request);
    }
}
