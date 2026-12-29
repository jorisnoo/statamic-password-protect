<?php

namespace Noo\PasswordProtect\Tests;

use Illuminate\Foundation\Application;
use Noo\PasswordProtect\ServiceProvider;
use Statamic\Testing\AddonTestCase;

abstract class TestCase extends AddonTestCase
{
    protected string $addonServiceProvider = ServiceProvider::class;

    private array $startConfig = [];

    private ?string $startSettings = null;

    protected function defineEnvironment($app): void
    {
        /** @var Application $app */
        $path = $app->resourcePath('addons/statamic-password-protect.yaml');
        $app['files']->delete($path);
        if ($this->startSettings !== null) {
            $app['files']->ensureDirectoryExists(dirname($path));
            $app['files']->put($path, $this->startSettings);
        }

        $app['config']->set('statamic.api.enabled', true);
        $app['config']->set('statamic.graphql.enabled', true);
        $app['config']->set($this->startConfig);
    }

    /** Start a new application, with settings and configuration in place before the addon boots. */
    public function restartApplication(array $config, ?string $settings = null): void
    {
        $this->startConfig = $config;
        $this->startSettings = $settings;
        $this->refreshApplication();
    }

    protected function tearDown(): void
    {
        try {
            $this->app['files']->delete($this->app->resourcePath('addons/statamic-password-protect.yaml'));
        } finally {
            parent::tearDown();
        }
    }
}
