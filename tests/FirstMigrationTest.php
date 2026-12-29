<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Noo\PasswordProtect\ServiceProvider;

const DEPLOYED_SETTINGS = <<<'YAML'
enabled: true
password: secret
authorization_salt: deployed
YAML;

function emptyDatabase(array $config = []): array
{
    return [
        'cache.default' => 'database',
        'database.default' => 'empty',
        'database.connections.empty' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        ...$config,
    ];
}

it('starts and runs the first migration with an empty database', function (array $config, ?string $settings) {
    $this->restartApplication(emptyDatabase($config), $settings);
    expect(Schema::hasTable('cache'))->toBeFalse();

    $this->artisan('migrate', ['--path' => base_path('migrations'), '--realpath' => true])->assertSuccessful();

    expect(Schema::hasTable('cache'))->toBeTrue();
})->with([
    'default settings' => [[], null],
    'protection off with static caching' => [['statamic.static_caching.strategy' => 'full'], null],
    'deployed protection' => [[], DEPLOYED_SETTINGS],
    'deployed protection with static caching' => [['statamic.static_caching.strategy' => 'full'], DEPLOYED_SETTINGS],
    'deployed protection with only nocache regions in the database' => [[
        'cache.default' => 'array',
        'statamic.static_caching.strategy' => 'full',
        'statamic.static_caching.nocache' => 'database',
    ], DEPLOYED_SETTINGS],
]);

it('clears the static cache for deployed protection on the first start after the migration', function () {
    $path = sys_get_temp_dir().'/password-protect-'.bin2hex(random_bytes(8));
    File::ensureDirectoryExists($path);
    File::put($path.'/page_.html', 'public page');

    try {
        $this->restartApplication(emptyDatabase([
            'statamic.static_caching.strategy' => 'full',
            'statamic.static_caching.strategies.full.path' => $path,
        ]), DEPLOYED_SETTINGS);
        $this->artisan('migrate', ['--path' => base_path('migrations'), '--realpath' => true])->assertSuccessful();
        app()->getProvider(ServiceProvider::class)->bootAddon();

        expect(File::exists($path.'/page_.html'))->toBeFalse();
    } finally {
        File::deleteDirectory($path);
    }
});

it('still reports an unavailable cache to web requests that have to clear the static cache', function () {
    $this->restartApplication(emptyDatabase(['statamic.static_caching.strategy' => 'full']), DEPLOYED_SETTINGS);
    (fn () => $this->isRunningInConsole = false)->call(app());

    expect(fn () => app()->getProvider(ServiceProvider::class)->bootAddon())->toThrow(QueryException::class);
});
