<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the portal private: no indexing, no framing, no referrer leaks of the
 * per-user URL, and a CSP that only allows this site's own scripts.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $viteDev = Vite::isRunningHot() ? ' '.rtrim((string) file_get_contents(public_path('hot'))) : '';
        $viteWs = $viteDev ? ' '.str_replace(['http://', 'https://'], ['ws://', 'wss://'], trim($viteDev)) : '';

        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self'".$viteDev,
            "style-src 'self' 'unsafe-inline'".$viteDev,
            "font-src 'self' data:",
            "img-src 'self' data:",
            "connect-src 'self'".$viteDev.$viteWs,
            "frame-ancestors 'none'",
            "form-action 'self'",
            "base-uri 'self'",
            "object-src 'none'",
        ]);

        $headers = [
            'X-Robots-Tag' => 'noindex, nofollow, noarchive, nosnippet',
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Content-Security-Policy' => $csp,
            'Cache-Control' => 'no-store, private',
        ];
        if (app()->environment('production')) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        foreach ($headers as $name => $value) {
            $response->headers->set($name, $value);
        }

        return $response;
    }
}
