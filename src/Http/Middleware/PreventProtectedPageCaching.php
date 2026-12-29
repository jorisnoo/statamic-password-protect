<?php

namespace Noo\PasswordProtect\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Noo\PasswordProtect\Security\PasswordSettings;
use Symfony\Component\HttpFoundation\Response;

class PreventProtectedPageCaching
{
    public const ALLOWED = 'password_protect_cache_write_allowed';

    public function __construct(private PasswordSettings $passwords) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $cachesPages = (bool) config('statamic.static_caching.strategy');

        // This middleware runs inside Statamic's cache writer. Cache-Control alone
        // does not prevent the full-measure driver from writing a public file.
        // Protection may have been turned on while the page was rendering, so also
        // read the stored settings again, not just those this request started with.
        if ($this->passwords->isEnabled($this->passwords->settings($request))
            || ($cachesPages && $this->passwords->isEnabled())) {
            $response->headers->set('X-Statamic-Uncacheable', 'true');
        } elseif ($cachesPages) {
            $request->attributes->set(self::ALLOWED, true);
        }

        return $response;
    }
}
