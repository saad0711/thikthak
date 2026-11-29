<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureProviderIsVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $profile = $request->user()?->providerProfile;

        if (! $profile?->isVerified()) {
            abort(403, 'Provider verification is required for this action.');
        }

        return $next($request);
    }
}
