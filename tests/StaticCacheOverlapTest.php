<?php

use Illuminate\Http\Response;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Noo\PasswordProtect\Security\PasswordAccess;
use Noo\PasswordProtect\Security\PasswordSettings;
use Noo\PasswordProtect\ServiceProvider;
use Statamic\Events\AddonSettingsSaved;
use Statamic\Events\AddonSettingsSaving;
use Statamic\Facades\Addon;
use Statamic\StaticCaching\Replacer;

/** Runs a callback after Statamic decides to cache a page, just before it writes the file. */
class CallbackBeforeWrite implements Replacer
{
    public static ?Closure $callback = null;

    public function prepareResponseToCache(Response $response, Response $initial)
    {
        [$callback, self::$callback] = [self::$callback, null];
        $callback && $callback();
    }

    public function replaceInCachedResponse(Response $response) {}
}

function saveProtection(bool $enabled, string $password = 'secret'): void
{
    Addon::get(PasswordSettings::ADDON)->settings()
        ->set('enabled', $enabled)
        ->set('password', $password)
        ->save();
}

function startAddon(): void
{
    app()->getProvider(ServiceProvider::class)->bootAddon();
}

function publicFiles(): array
{
    $path = config('statamic.static_caching.strategies.full.path');

    return File::isDirectory($path)
        ? array_map(fn ($file) => $file->getFilename(), File::allFiles($path))
        : [];
}

beforeEach(function () {
    config([
        'statamic.static_caching.strategy' => 'full',
        'statamic.static_caching.strategies.full.path' => sys_get_temp_dir().'/password-protect-'.bin2hex(random_bytes(8)),
        'statamic.static_caching.replacers' => [CallbackBeforeWrite::class],
    ]);
    CallbackBeforeWrite::$callback = null;
    // Let the test routes match before Statamic's catch-all page route.
    Route::getRoutes()->getByName('statamic.site')->fallback();
    Route::get('/page', fn () => 'public page')->middleware(['web', 'statamic.web']);
});

afterEach(function () {
    File::deleteDirectory(config('statamic.static_caching.strategies.full.path'));
});

it('writes public pages while protection is off and clears them when it is turned on', function () {
    $this->get('/page')->assertOk();
    expect(publicFiles())->toBe(['page_.html']);

    saveProtection(false);
    expect(publicFiles())->toBe(['page_.html']);

    saveProtection(true);
    expect(publicFiles())->toBe([]);
    $this->get('/page')->assertRedirect(route('statamic.password-protect.show'));
    expect(publicFiles())->toBe([]);

    saveProtection(false);
    $this->get('/page')->assertOk();
    expect(publicFiles())->toBe(['page_.html']);
});

it('does not keep a page that was still rendering when protection was turned on', function () {
    Route::get('/slow', function () {
        saveProtection(true);

        return 'public page';
    })->middleware(['web', 'statamic.web']);

    // The header means the file was never written, rather than written and then removed.
    $this->get('/slow')->assertOk()->assertSee('public page')->assertHeader('X-Statamic-Uncacheable');

    expect(publicFiles())->toBe([]);
});

it('does not keep a page written between the start of the save and the stored settings', function () {
    $written = null;
    Event::listen(AddonSettingsSaving::class, function () use (&$written) {
        $this->get('/page')->assertOk();
        $written = publicFiles();
    });

    saveProtection(true);

    expect($written)->toBe(['page_.html'])->and(publicFiles())->toBe([]);
});

it('does not keep a page when protection is turned on between the last check and the write', function () {
    CallbackBeforeWrite::$callback = fn () => saveProtection(true);

    $this->get('/page')->assertOk()->assertSee('public page');

    expect(CallbackBeforeWrite::$callback)->toBeNull()->and(publicFiles())->toBe([]);
});

it('does not write a page that started protected when protection is turned off while it renders', function () {
    saveProtection(true);
    Route::get('/slow', function () {
        saveProtection(false);

        return 'authorized page';
    })->middleware(['web', 'statamic.web']);
    $this->post(route('statamic.password-protect.verify'), ['password' => 'secret'])->assertRedirect('/');

    $this->get('/slow')->assertOk()->assertSee('authorized page');

    expect(publicFiles())->toBe([]);
});

it('clears a leftover page when the settings are saved again with the same password', function () {
    saveProtection(true);
    startAddon();
    $path = config('statamic.static_caching.strategies.full.path');
    File::ensureDirectoryExists($path);
    File::put($path.'/left_.html', 'public page');

    Addon::get(PasswordSettings::ADDON)->settings()->set('title', 'New title')->save();

    expect(publicFiles())->toBe([]);
});

it('clears a page that version 0.3.0 left behind on the first start after upgrading', function () {
    saveProtection(true);
    $passwords = app(PasswordSettings::class);
    cache()->forever(
        'statamic-password-protect:static-cache-fingerprint:'.hash('sha256', gethostname().'|'.public_path()),
        app(PasswordAccess::class)->fingerprint($passwords->passwordHash(), $passwords->authorizationSalt()),
    );
    $path = config('statamic.static_caching.strategies.full.path');
    File::ensureDirectoryExists($path);
    File::put($path.'/left_.html', 'public page');

    startAddon();

    expect(publicFiles())->toBe([]);
});

it('clears on the next start when the clear after the save did not run', function () {
    Event::listen(AddonSettingsSaving::class, function () {
        $this->get('/page')->assertOk();
    });

    Event::fakeFor(fn () => saveProtection(true), [AddonSettingsSaved::class]);
    expect(publicFiles())->toBe(['page_.html']);

    startAddon();
    expect(publicFiles())->toBe([]);
});

it('clears once more when deployed settings turn the same password off and on again', function () {
    saveProtection(true);
    startAddon();
    $file = Addon::get(PasswordSettings::ADDON)->settings()->path();
    $enabled = File::get($file);

    File::put($file, str_replace('enabled: true', 'enabled: false', $enabled));
    startAddon();
    $this->get('/page')->assertOk();
    expect(publicFiles())->toBe(['page_.html']);

    File::put($file, $enabled);
    startAddon();
    expect(publicFiles())->toBe([]);
});
