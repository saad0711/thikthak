<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks unverified providers from quoting or performing verified-only actions (F5 / F17).
 */
class EnsureProviderIsVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $profile = $request->user()?->providerProfile;

        if (! $profile || ! $profile->isVerified()) {
            abort(403, 'Only verified providers can submit or manage quotations.');
        }

        return $next($request);
    }
}
