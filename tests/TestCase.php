<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Tests;

use Illuminate\Foundation\Application;
use Statamic\Addons\Manifest;
use Statamic\Testing\AddonTestCase;
use UAMSWeb\Aether\Lms\ServiceProvider;

/**
 * Base class for the Integration suite: boots a minimal Statamic through
 * Orchestra Testbench with this add-on's provider registered, and every installed
 * `uams-web/*` add-on (those it requires and theirs) booted beside it.
 */
abstract class TestCase extends AddonTestCase
{
    /**
     * The installed `uams-web/*` add-ons, once read.
     *
     * @var ?array<string, array{id: string, slug: ?string, version: string, namespace: string, autoload: string, provider: class-string}>
     */
    private static ?array $requiredAddons = null;

    /**
     * The add-on provider Statamic's test case registers before each test.
     *
     * @var string Class name of this add-on's service provider.
     */
    protected string $addonServiceProvider = ServiceProvider::class;

    /**
     * Give each parallel worker its own add-on manifest.
     *
     * Testbench's workers share one application skeleton, and Testbench gives each
     * its own `services.php` and `packages.php` but not Statamic's `addons.php`.
     * On Windows two workers rewriting that file at once can fail with "Access is
     * denied" (UAMS-Web/aether-logo-list#89). Statamic reads `STATAMIC_ADDONS_CACHE`
     * when its provider registers, so it is set on every boot before that:
     * Testbench calls this method ahead of registering providers, while
     * `getEnvironmentSetUp()` runs after they have registered.
     *
     * @param  Application  $app  The application being configured.
     * @return array<int, class-string> The providers to register, in boot order.
     */
    #[\Override]
    protected function getPackageProviders($app)
    {
        // Point Statamic's add-on manifest at this worker's file, if any
        $manifest = self::addonsCachePath($_SERVER['TEST_TOKEN'] ?? null);
        if ($manifest !== null) {
            $_SERVER['STATAMIC_ADDONS_CACHE'] = $manifest;
        }

        // Register the installed add-ons this one builds on ahead of it, as a host's package discovery does
        $providers = parent::getPackageProviders($app);
        $position = array_search($this->addonServiceProvider, $providers, true);
        array_splice($providers, $position === false ? count($providers) : $position, 0, array_column(self::requiredAddons(), 'provider'));

        return $providers;
    }

    /**
     * The installed `uams-web/*` Statamic add-ons, as Statamic's add-on manifest lists them.
     *
     * Statamic's `AddonTestCase` lists only this add-on in the manifest and registers only
     * its provider, so the add-ons it requires would be installed but never booted, and a
     * blueprint importing one of their fieldsets could not resolve. Every installed
     * `uams-web/*` add-on is listed, the transitive ones included, in Composer's install
     * order; the list is read once per process.
     *
     * @return array<string, array{id: string, slug: ?string, version: string, namespace: string, autoload: string, provider: class-string}> Each add-on's manifest entry, keyed by package name.
     */
    public static function requiredAddons(): array
    {
        // Reuse the list once read, since every test boots the same installed packages
        if (self::$requiredAddons !== null) {
            return self::$requiredAddons;
        }

        // Read the packages Composer installed
        /** @var array{packages: list<array{name: string, type?: string, autoload?: array{psr-4?: array<string, string>}, extra?: array{statamic?: array{slug?: string}, laravel?: array{providers?: list<class-string>}}}>} $installed */
        $installed = json_decode((string) file_get_contents(__DIR__.'/../vendor/composer/installed.json'), true, flags: JSON_THROW_ON_ERROR);

        // Keep each uams-web add-on that names a provider, in Statamic's manifest shape
        $addons = [];
        foreach ($installed['packages'] as $package) {
            $provider = $package['extra']['laravel']['providers'][0] ?? null;
            if (! str_starts_with($package['name'], 'uams-web/') || ($package['type'] ?? null) !== 'statamic-addon' || $provider === null) {
                continue;
            }

            $namespace = substr($provider, 0, (int) strrpos($provider, '\\'));
            $addons[$package['name']] = [
                'id' => $package['name'],
                'slug' => $package['extra']['statamic']['slug'] ?? null,
                'version' => 'dev-main',
                'namespace' => $namespace,
                'autoload' => $package['autoload']['psr-4'][$namespace.'\\'] ?? 'src',
                'provider' => $provider,
            ];
        }

        return self::$requiredAddons = $addons;
    }

    /**
     * Give each parallel worker its own license-check cache, after Statamic's
     * test case sets the shared one, and its own search index directory.
     *
     * Every authenticated Control Panel page asks Statamic's license check, which
     * takes a file lock in the `outpost` cache store. Statamic's `AddonTestCase`
     * points that store at one directory for every worker, so on Windows a worker
     * opening the lock file while another holds it fails with "Permission denied",
     * failing whichever test was rendering a page (UAMS-Web/aether-multisite-forms#126). A directory per worker
     * keeps the lock and the cached response apart, and still keeps the response
     * between tests, so the check does not reach the network on every test.
     *
     * Statamic sets the store here rather than in `defineEnvironment()`, which runs
     * first, so the override must follow the parent call.
     *
     * @param  Application  $app  The application being configured.
     */
    #[\Override]
    protected function getEnvironmentSetUp($app): void
    {
        // Let Statamic's test case configure the environment first
        parent::getEnvironmentSetUp($app);

        // List the add-ons this one builds on beside it, so their providers boot as add-ons
        $manifest = $app->make(Manifest::class);
        $manifest->manifest = array_merge(self::requiredAddons(), $manifest->manifest ?? []);

        // Point the license-check cache at this worker's directory, if any
        $path = self::outpostCachePath($_SERVER['TEST_TOKEN'] ?? null);
        if ($path !== null) {
            $app['config']->set('cache.stores.outpost.path', $path);
        }

        // Point the search indexes at this worker's directory, if any
        $search = self::searchIndexPath($_SERVER['TEST_TOKEN'] ?? null);
        if ($search !== null) {
            $app['config']->set('statamic.search.drivers.local.path', $search);
        }
    }

    /**
     * The license-check cache directory for a parallel worker token, or null
     * outside a parallel run.
     *
     * @param  mixed  $token  The parallel worker token, or null outside a parallel run.
     * @return ?string The worker's cache directory, or null without a usable token.
     */
    public static function outpostCachePath(mixed $token): ?string
    {
        return is_string($token) || is_int($token) ? storage_path("framework/cache/outpost-data-{$token}") : null;
    }

    /**
     * The search index directory for a parallel worker token, or null outside a
     * parallel run.
     *
     * Saving an entry updates Statamic's local search indexes, and the first save
     * creates their directory with a check followed by a `mkdir()` that is not
     * forced. When every worker shares Statamic's one directory, two workers that
     * both find it missing race, and the loser fails its test with
     * "mkdir(): File exists" (UAMS-Web/aether-lms#38). A directory per worker
     * leaves one process to create each.
     *
     * @param  mixed  $token  The parallel worker token, or null outside a parallel run.
     * @return ?string The worker's search index directory, or null without a usable token.
     */
    public static function searchIndexPath(mixed $token): ?string
    {
        return is_string($token) || is_int($token) ? storage_path("statamic/search-{$token}") : null;
    }

    /**
     * The add-on manifest path for a parallel worker token, or null outside a
     * parallel run. It is relative to the application's base path, because
     * Statamic treats a Windows drive path as relative.
     *
     * @param  mixed  $token  The parallel worker token, or null outside a parallel run.
     * @return ?string The worker's manifest path, or null without a usable token.
     */
    public static function addonsCachePath(mixed $token): ?string
    {
        return is_string($token) || is_int($token) ? "bootstrap/cache/test_{$token}_addons.php" : null;
    }

    /**
     * Give the application an encryption key, which a Control Panel request
     * needs for its session, and register the REST and GraphQL routes.
     *
     * @param  Application  $app  The application being configured.
     */
    protected function defineEnvironment($app): void
    {
        // Set an encryption key for the session
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));

        // Statamic registers the REST and GraphQL routes while booting, and only when
        // enabled, so they are enabled here; which resources they expose, and the Pro
        // edition they require, are read per request and left to each test.
        $app['config']->set('statamic.api.enabled', true);
        $app['config']->set('statamic.graphql.enabled', true);
    }
}
