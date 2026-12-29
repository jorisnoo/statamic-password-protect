<?php

namespace Noo\PasswordProtect\Listeners;

use Noo\PasswordProtect\Security\PasswordSettings;
use Noo\PasswordProtect\Security\StaticCacheGuard;
use Statamic\Events\AddonSettingsSaved;

class ClearStaticCacheAfterSave
{
    public function __construct(
        private PasswordSettings $passwords,
        private StaticCacheGuard $staticCache,
    ) {}

    public function handle(AddonSettingsSaved $event): void
    {
        $settings = $event->settings;

        if ($settings->addon()->id() !== PasswordSettings::ADDON) {
            return;
        }

        if ($this->passwords->isEnabled($settings)) {
            $this->staticCache->clear();
        } else {
            $this->staticCache->synchronize(false);
        }
    }
}
