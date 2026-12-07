<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/** The API is used with a key (not with a browser session), and not with the key of a deleted account. */
class RequireApiKey
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (! $user || ! $user->currentAccessToken() instanceof PersonalAccessToken || $user->anonymized_at) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        return $next($request);
    }
}
