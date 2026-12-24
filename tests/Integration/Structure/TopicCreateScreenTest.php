<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * The topic create screen renders the blueprint the add-on serves.
 *
 * @command  vendor/bin/pest tests/Integration/Structure/TopicCreateScreenTest.php
 */
beforeEach(function (): void {
    // Install the collections and sign in, in this test's own content directory
    $this->contentDirectory = controlPanelContent($this);
});

afterEach(function (): void {
    // Remove what the test wrote
    File::deleteDirectory($this->contentDirectory);
});

it('renders the topic create screen from the served blueprint', function (): void {
    // Open the create screen
    $response = createScreen($this, Structure::TOPICS);

    // Expect the page, carrying a field only the served blueprint has
    $response->assertOk()->assertSee('page_builder');
});
