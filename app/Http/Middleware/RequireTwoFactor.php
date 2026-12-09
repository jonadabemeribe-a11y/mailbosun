<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * After the password, every login also needs the 6-digit code from the person's authenticator app.
 * Nobody gets in without it: someone who has not set the app up yet is sent to set it up first.
 */
class RequireTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            return $next($request);
        }
        if (! $user->hasTwoFactor()) {
            return redirect()->route('two-factor.setup');
        }
        if ($request->session()->get('two_factor_passed') !== $user->id) {
            return redirect()->route('two-factor.challenge');
        }

        return $next($request);
    }
}
