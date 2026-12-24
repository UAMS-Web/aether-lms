<?php

declare(strict_types=1);

use UAMSWeb\Aether\Lms\Enrollment\EnrollmentState;

/**
 * The sign-in address sends a visitor back only to a path on the site.
 *
 * @command  vendor/bin/pest tests/Integration/Enrollment/LoginUrlTest.php
 */
it('adds the course path as `redirect`, and only a site-relative one', function (string $login, ?string $back, string $expected): void {
    // Configure the sign-in address
    config()->set('aether-lms.enrollment.login_url', $login);

    // Expect the address built for the path
    expect(EnrollmentState::loginUrl($back))->toBe($expected);
})->with([
    'a course path' => ['/login', '/courses/intro', '/login?redirect=%2Fcourses%2Fintro'],
    'an address with a query' => ['/account?tab=sign-in', '/courses/intro', '/account?tab=sign-in&redirect=%2Fcourses%2Fintro'],
    'no path' => ['/login', null, '/login'],
    'another host' => ['/login', 'https://elsewhere.example/', '/login'],
    'a protocol-relative host' => ['/login', '//elsewhere.example/', '/login'],
    'an empty setting' => ['', '/courses/intro', '/login?redirect=%2Fcourses%2Fintro'],
]);
