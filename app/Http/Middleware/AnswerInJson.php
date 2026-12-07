<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** The API answers in JSON, errors included, also to a client that does not say it wants JSON (it would be sent to the sign-in page). */
class AnswerInJson
{
    public function handle(Request $request, Closure $next)
    {
        $request->headers->set('Accept', 'application/json');

        return $next($request);
    }
}
