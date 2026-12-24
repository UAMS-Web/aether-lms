<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms;

use Illuminate\Console\Command;
use Statamic\Providers\AddonServiceProvider;
use UAMSWeb\Aether\Lms\Console\InstallCollections;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * Service provider for the add-on.
 *
 * The host application discovers it through `extra.laravel.providers` in
 * `composer.json`. Register the add-on's tags, fieldtypes, listeners, routes and
 * the like here, using the properties `AddonServiceProvider` documents, or in
 * `bootAddon()` for anything that needs Statamic booted first.
 */
class ServiceProvider extends AddonServiceProvider
{
    /**
     * The Vite build of the Control Panel assets. `input` and `publicDirectory`
     * must match `vite.config.js`; the built files are committed under
     * `resources/dist`.
     *
     * @var array{input: list<string>, publicDirectory: string}
     */
    // A property default holds no executable line, so coverage reports each item as uncovered
    // although tests/Unit/ViteBuildTest.php pins the whole array against vite.config.js.
    // The one marker below removes all four item mutants, for that one reason.
    // check-mutate-ignore-breadth reports a marker that removes more than one, so it is recorded
    // in tests/mutate-ignore-breadth.baseline.json; remove that entry when the marker goes.
    // @pest-mutate-ignore: RemoveArrayItem
    protected $vite = [
        'input' => [
            'resources/js/cp.js',
            'resources/css/cp.css',
        ],
        'publicDirectory' => 'resources/dist',
    ];

    /**
     * The Artisan commands the add-on registers.
     *
     * @var list<class-string<Command>>
     */
    protected $commands = [
        InstallCollections::class,
    ];

    /**
     * Boot the add-on once Statamic has booted.
     */
    public function bootAddon(): void
    {
        // Serve the course, lesson and topic blueprints, unless the structure feature is off
        Structure::registerBlueprints();

        // Offer the learner record tables to the host's `php artisan migrate`, whatever the feature switches say,
        // so turning a feature off never leaves its data without a schema
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }
}
