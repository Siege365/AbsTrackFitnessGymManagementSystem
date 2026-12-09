<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifySecurityApiToken
{
    /**
     * Authenticate stateless headless/CI requests using Bearer token or X-Security-Token header.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $configuredToken = (string) config('services.security.api_token');

        if ($configuredToken === '') {
            return response()->json([
                'success' => false,
                'message' => 'Headless security API token is not configured on this server (set SECURITY_API_TOKEN in .env).',
            ], 503);
        }

        $providedToken = (string) ($request->bearerToken() ?: $request->header('X-Security-Token', ''));

        if ($providedToken === '' || !hash_equals($configuredToken, $providedToken)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Invalid or missing CyberShield API token.',
            ], 401);
        }

        return $next($request);
    }
}

