<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/** Only lets Claude in from a private network, and only with the token of an account that is turned on. */
class AllowClaude
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! IpUtils::checkIp((string) $request->ip(), IpUtils::PRIVATE_RANGES)) {
            return response()->json(['message' => 'Claude can only connect from your own network.'], 403);
        }

        if (auth('claude')->user()?->is_active !== true) {
            return response()->json(['message' => 'The token doesn\'t work. Create a new one on the Claude page of MakerTracker.'], 401);
        }

        // What Claude saves is saved by this account.
        auth()->shouldUse('claude');

        return $next($request);
    }
}
