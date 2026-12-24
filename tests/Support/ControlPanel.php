<?php

declare(strict_types=1);

use Illuminate\Testing\PendingCommand;
use Illuminate\Testing\TestResponse;
use Orchestra\Testbench\TestCase;
use Statamic\Assets\AssetContainer as StatamicAssetContainer;
use Statamic\Auth\File\User;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Collection;
use Statamic\Facades\Fieldset;
use Symfony\Component\HttpFoundation\Response;

/**
 * Install the collections the way a site does and sign in as a super user, in a
 * content directory of the test's own.
 *
 * @param  TestCase  $test  The running test.
 * @return string The content directory, which the test deletes when it is done.
 */
function controlPanelContent(TestCase $test): string
{
    // Give this test its own content directory
    $directory = isolateContent();

    // Create the collections the way a site does, and sign in as a super user
    mustBe(PendingCommand::class, $test->artisan('aether-lms:install-collections'), 'install command')->assertExitCode(0);
    $user = new User;
    $user->id('editor');
    $user->email('editor@example.test');
    $user->makeSuper();

    $test->actingAs($user);

    return $directory;
}

/**
 * Open a collection's create screen, with stand-ins for what a site gives the
 * page builder.
 *
 * The page builder's video sets import the site's own `digital_source_type`
 * fieldset, and its entries and assets fields name the site's collections and
 * asset containers, so a fixture and empty stand-ins take their place, as the page
 * builder's own tests do.
 *
 * @param  TestCase  $test  The running test.
 * @param  string  $collection  The collection handle.
 * @return TestResponse<Response> The create screen.
 */
function createScreen(TestCase $test, string $collection): TestResponse
{
    // Stand in for the site's fieldset, collections and asset containers
    Fieldset::setDirectory(__DIR__.'/../Fixtures/host-fieldsets');
    $hostCollections = ['calculators', 'clinical_conditions', 'clinical_expertise', 'clinical_locations', 'clinical_resources', 'clinical_services', 'clinical_specializations', 'people', 'subject_matter', 'geographic_locations'];
    foreach ($hostCollections as $hostCollection) {
        mustBe(StatamicCollection::class, Collection::make($hostCollection), "collection {$hostCollection}")->save();
    }
    foreach (['audio', 'captions', 'files', 'images', 'logos', 'portraits', 'portraits_wide'] as $handle) {
        $container = mustBe(StatamicAssetContainer::class, AssetContainer::make($handle), "asset container {$handle}");
        $container->disk('local');
        $container->save();
    }

    // Open the collection's create screen
    return $test->get(mustBeString(cp_route('collections.entries.create', [$collection, 'default']), 'create screen URL'));
}
