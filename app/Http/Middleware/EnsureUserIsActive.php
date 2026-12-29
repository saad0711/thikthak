<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logs out an account that has been deactivated (by its owner, or later by an admin in F20).
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Deactivated, or suspended or banned by an admin (F20) while logged in.
        if ($user && ($blocked = $user->accessBlockedMessage())) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => $blocked]);
        }

        return $next($request);
    }
}
