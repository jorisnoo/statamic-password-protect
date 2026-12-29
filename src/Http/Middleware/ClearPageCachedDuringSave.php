<?php

namespace Noo\PasswordProtect\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Noo\PasswordProtect\Security\PasswordSettings;
use Noo\PasswordProtect\Security\StaticCacheGuard;
use Symfony\Component\HttpFoundation\Response;

class ClearPageCachedDuringSave
{
    public function __construct(
        private PasswordSettings $passwords,
        private StaticCacheGuard $staticCache,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // This middleware runs outside Statamic's cache writer. A save can turn protection
        // on and clear the cache after PreventProtectedPageCaching allowed a write, but
        // before the file exists. If protection still looks off here, a save that turns it
        // on has yet to run its own clear, which then finds the file.
        if ($request->attributes->has(PreventProtectedPageCaching::ALLOWED) && $this->passwords->isEnabled()) {
            $this->staticCache->clear();
        }

        return $response;
    }
}
