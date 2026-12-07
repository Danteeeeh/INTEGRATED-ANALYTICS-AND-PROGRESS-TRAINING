<?php

namespace App\Http\Middleware;

use App\Services\LiveKitTokenService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // The built-in virtual classroom captures the camera and microphone
        // from this origin. An empty allowlist ("camera=()") tells the browser
        // to refuse getUserMedia, so the room could join but never publish.
        $response->headers->set('Permissions-Policy', 'camera=(self), microphone=(self), geolocation=()');

        if (! app()->environment('local', 'testing') && $request->secure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Skipped in local so the Vite dev server (HMR websocket + inline
        // client) keeps working. 'unsafe-inline' for script/style is required
        // by the existing inline dashboard scripts and style attributes;
        // everything else is locked to this origin plus the embeds in use.
        if (! app()->environment('local')) {
            $connectSrc = "'self'";
            $livekitUrl = '';
            try {
                $livekitUrl = app(LiveKitTokenService::class)->serverUrl();
            } catch (Throwable) {
                $livekitUrl = (string) config('services.livekit.url', '');
            }
            if ($livekitUrl !== '') {
                $host = parse_url($livekitUrl, PHP_URL_HOST);
                $port = parse_url($livekitUrl, PHP_URL_PORT);
                $scheme = strtolower((string) parse_url($livekitUrl, PHP_URL_SCHEME));
                if ($host) {
                    $authority = $port ? $host.':'.$port : $host;
                    if ($scheme === 'ws' || $scheme === 'http') {
                        $connectSrc .= ' http://'.$authority.' ws://'.$authority;
                    } else {
                        $connectSrc .= ' https://'.$authority.' wss://'.$authority;
                    }
                }
            }

            $csp = implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'unsafe-inline'",
                "style-src 'self' 'unsafe-inline'",
                'img-src \'self\' data: blob: https:',
                "font-src 'self' data:",
                'connect-src '.$connectSrc,
                "media-src 'self' blob: https:",
                "frame-src 'self' https://www.youtube-nocookie.com https://www.youtube.com https://player.vimeo.com",
                "worker-src 'self' blob:",
                "object-src 'none'",
                "base-uri 'self'",
                "frame-ancestors 'self'",
                "form-action 'self'",
            ]);

            $response->headers->set('Content-Security-Policy', $csp);
        }

        return $response;
    }
}
