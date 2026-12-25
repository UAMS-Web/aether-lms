<?php

declare(strict_types=1);

use UAMSWeb\Aether\Lms\Enrollment\CourseAccess;

/**
 * `CourseAccess::isWebAddress()` passes relative, `http` and `https` addresses
 * and refuses every other scheme, and the tricks browsers forgive.
 *
 * @command  vendor/bin/pest tests/Unit/Enrollment/WebAddressTest.php
 */
it('accepts a relative, http or https address', function (string $url): void {
    expect(CourseAccess::isWebAddress($url))->toBeTrue();
})->with([
    'site-relative' => '/lms_courses/basics',
    'relative' => 'basics',
    'a query' => '?page=2',
    'a fragment' => '#outline',
    'a colon after the path starts' => '/courses/time:10',
    'http' => 'http://example.test/a',
    'https in capitals' => 'HTTPS://example.test/a',
    'markup to escape' => '/a"><b>x',
]);

it('refuses any other scheme, and the forms a browser reads as one', function (string $url): void {
    expect(CourseAccess::isWebAddress($url))->toBeFalse();
})->with([
    'empty' => '',
    'javascript' => 'javascript:alert(1)',
    'javascript in capitals' => 'JavaScript:alert(1)',
    'data' => 'data:text/html,<script>alert(1)</script>',
    'vbscript' => 'vbscript:alert(1)',
    'mailto' => 'mailto:someone@example.test',
    'a leading space' => ' javascript:alert(1)',
    'a tab inside the scheme' => "java\tscript:alert(1)",
    'a newline inside the scheme' => "java\nscript:alert(1)",
    'a control character' => "\x01javascript:alert(1)",
    'protocol-relative' => '//evil.test/a',
    // Browsers drop a tab or a newline anywhere in an address, and spaces before it, so each of these is protocol-relative once read
    'a tab between the slashes' => "/\t/evil.test/a",
    'a newline between the slashes' => "/\n/evil.test/a",
    'a leading space before the slashes' => ' //evil.test/a',
    'a backslash' => '/\\evil.test/a',
]);
