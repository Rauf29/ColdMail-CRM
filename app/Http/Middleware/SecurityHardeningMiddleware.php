<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHardeningMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        // Keep public webhooks and unsubscribe endpoints accessible globally
        if ($request->is('unsubscribe/*') || $request->is('dialer/voice/*') || $request->is('webhooks/twilio/*')) {
            $response = $next($request);
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
            $response->headers->set('X-Content-Type-Options', 'nosniff');
            return $response;
        }

        // HTTPS enforcement for production
        if (config('app.env') === 'production' && config('security.force_https', true) && !$request->secure()) {
            return redirect()->secure($request->getRequestUri());
        }

        // Optional IP allowlist for admin access (exempts webhooks above)
        $allowedIps = config('security.allowed_ips', []);
        if (!empty($allowedIps) && !in_array($request->ip(), $allowedIps, true)) {
            abort(403, 'Access denied from this IP address.');
        }

        $response = $next($request);
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        if ($request->secure() || config('security.force_https', false)) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
