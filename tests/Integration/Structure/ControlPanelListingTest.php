<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * The installed collections appear in the Control Panel's collection list.
 *
 * @command  vendor/bin/pest tests/Integration/Structure/ControlPanelListingTest.php
 */
beforeEach(function (): void {
    // Install the collections and sign in, in this test's own content directory
    $this->contentDirectory = controlPanelContent($this);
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
