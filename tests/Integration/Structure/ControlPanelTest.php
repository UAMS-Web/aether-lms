<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Testing\PendingCommand;
use Statamic\Assets\AssetContainer as StatamicAssetContainer;
use Statamic\Auth\File\User;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Collection;
use Statamic\Facades\Fieldset;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * The installed collections appear in the Control Panel, and each one's create
 * screen renders the blueprint the add-on serves.
 *
 * @command  vendor/bin/pest tests/Integration/Structure/ControlPanelTest.php
 */
beforeEach(function (): void {
    // Give this test its own content directory
    $this->contentDirectory = isolateContent();

    // Create the collections the way a site does, and sign in as a super user
    mustBe(PendingCommand::class, $this->artisan('aether-lms:install-collections'), 'install command')->assertExitCode(0);
    $user = new User;
    $user->id('editor');
    $user->email('editor@example.test');
    $user->makeSuper();
    $this->actingAs($user);
});

afterEach(function (): void {
    // Remove what the test wrote
    File::deleteDirectory($this->contentDirectory);
});

it('lists the three collections in the Control Panel', function (): void {
    // Open the collections index
    $response = $this->get(mustBeString(cp_route('collections.index'), 'collections index URL'));

    // Expect each collection listed by its title and handle
    $response->assertOk();
    foreach (Structure::COLLECTIONS as $handle => $title) {
        $response->assertSee($handle)->assertSee($title);
    }
});

it('renders the create screen of each collection from the served blueprint', function (string $collection, string $field): void {
    // Stand in for the site's own `digital_source_type` fieldset, which the page builder's video sets import
    Fieldset::setDirectory(dirname(__DIR__, 2).'/Fixtures/host-fieldsets');

    // Stand in for the site's collections and asset containers, which the page builder's entries and assets fields name, as its own tests do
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
    $response = $this->get(mustBeString(cp_route('collections.entries.create', [$collection, 'default']), 'create screen URL'));

    // Expect the page, carrying a field only the served blueprint has
    $response->assertOk()->assertSee($field);
})->with([
    'course' => [Structure::COURSES, 'access_mode'],
    'lesson' => [Structure::LESSONS, 'page_builder'],
    'topic' => [Structure::TOPICS, 'page_builder'],
]);
