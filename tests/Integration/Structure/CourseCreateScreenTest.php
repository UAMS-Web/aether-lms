<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * The course create screen renders the blueprint the add-on serves.
 *
 * @command  vendor/bin/pest tests/Integration/Structure/CourseCreateScreenTest.php
 */
beforeEach(function (): void {
    // Install the collections and sign in, in this test's own content directory
    $this->contentDirectory = controlPanelContent($this);
});

afterEach(function (): void {
    // Remove what the test wrote
    File::deleteDirectory($this->contentDirectory);
});

it('renders the course create screen from the served blueprint', function (): void {
    // Open the create screen
    $response = createScreen($this, Structure::COURSES);

    // Expect the page, carrying a field only the served blueprint has
    $response->assertOk()->assertSee('access_mode');
});
