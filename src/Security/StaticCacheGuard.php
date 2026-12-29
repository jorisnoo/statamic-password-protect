<?php

namespace Noo\PasswordProtect\Security;

use Illuminate\Contracts\Cache\Repository;
use Statamic\StaticCaching\StaticCacheManager;

class StaticCacheGuard
{
    // Up to 0.3.0 this was "static-cache-fingerprint", which could be recorded while a public
    // page was left behind. The new name makes upgraded sites clear once.
    private const CACHE_KEY = 'statamic-password-protect:static-cache-cleared-for';

    public function __construct(
        private StaticCacheManager $staticCache,
        private Repository $cache,
    ) {}

    public function synchronize(bool $enabled, ?string $fingerprint = null): void
    {
        if (! config('statamic.static_caching.strategy')) {
            return;
        }

        if (! $enabled) {
            $this->cache->forget($this->cacheKey());

            return;
        }

        if ($fingerprint && $this->cache->get($this->cacheKey()) !== $fingerprint) {
            $this->staticCache->flush();
            $this->cache->forever($this->cacheKey(), $fingerprint);
        }
    }

    /**
     * Clear pages even when the current password was synchronized before. The next start
     * clears once more and records it, which also covers a clear that failed halfway.
     */
    public function clear(): void
    {
        if (! config('statamic.static_caching.strategy')) {
            return;
        }

        $this->cache->forget($this->cacheKey());
        $this->staticCache->flush();
    }

    private function cacheKey(): string
    {
        return self::CACHE_KEY.':'.hash('sha256', gethostname().'|'.public_path());
    }
}
