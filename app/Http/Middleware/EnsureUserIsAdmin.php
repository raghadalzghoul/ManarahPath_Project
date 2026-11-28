<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    /**
     * Allow the request only for logged-in, active admins.
     * Must run after auth:sanctum.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isAdmin()) {
            return response()->json(['message' => 'Forbidden. Admins only.'], 403);
        }

        if (! $user->is_active) {
            return response()->json(['message' => 'Your account is suspended.'], 403);
        }

        return $next($request);
    }
}
