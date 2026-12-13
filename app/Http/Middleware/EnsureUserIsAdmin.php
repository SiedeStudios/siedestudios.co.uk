<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Signed-in clients just get sent back to their portal.
        if ($user && ! $user->is_admin && $user->client_id) {
            return redirect()->route('portal.dashboard');
        }

        // Re-check the allowlist on every request so removing an ID revokes access immediately.
        if (! $user?->isAdmin()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('error', 'That Discord account is not authorised for the admin panel.');
        }

        return $next($request);
    }
}
