<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureVerifiedSellerMiddleware
{
    // Selling actions (publishing products / creating transactions) require a verified
    // seller profile. Real approval must satisfy isReallyVerified() (manual_review or
    // provider). The demo_simulated clause only grants access in local/demo environments.
    public function handle(Request $request, Closure $next): Response
    {
        $profile = $request->user()?->sellerProfile;

        // Real verification always grants access.
        $allowed = $profile && $profile->isReallyVerified();

        // Demo verification only grants access in local/demo environments.
        if (! $allowed && $profile && $this->isDemoEnvironmentAllowed() && $profile->isDemoVerified()) {
            $allowed = true;
        }

        if (! $allowed) {
            return redirect()->route('seller.dashboard')
                ->with('error', 'Your seller account is not verified yet. You can publish products '
                    . 'and create selling transactions once verification is approved.');
        }

        return $next($request);
    }

    private function isDemoEnvironmentAllowed(): bool
    {
        return in_array(app()->environment(), ['local', 'testing'], true);
    }
}
