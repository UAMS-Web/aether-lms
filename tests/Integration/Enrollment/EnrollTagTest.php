<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Statamic\Facades\Antlers;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;

/**
 * `{{ lms_enroll }}` renders the enroll control a course and user call for.
 *
 * @command  vendor/bin/pest tests/Integration/Enrollment/EnrollTagTest.php
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Give the test its content, with one course of each access mode
    $this->directory = enrollmentContent();
    foreach (['open', 'free', 'closed'] as $mode) {
        enrollmentCourse($mode, $mode);
    }
});

afterEach(function (): void {
    // Remove the test's content
    (new Filesystem)->deleteDirectory($this->directory);
});

/**
 * Render a template through Antlers, trusted as a site's own template is.
 *
 * @param  string  $template  The template.
 * @param  array<string, mixed>  $context  The variables around it.
 * @return string The output.
 */
function renderEnrollTag(string $template, array $context = []): string
{
    return (string) Antlers::parse($template, $context, trusted: true);
}

it('offers a visitor a sign-in link back to a free course', function (): void {
    // Render the tag for a visitor
    $html = renderEnrollTag('{{ lms_enroll course="free" }}');

    // Expect the sign-in link and no form
    expect($html)->toContain('href="/login?redirect=%2Flms_courses%2Ffree"')
        ->and($html)->toContain('to enroll in free')
        ->and($html)->not->toContain('<form');
});

it('offers a signed-in user the enroll form for a free course, with the CSRF field', function (): void {
    // Render the tag for a signed-in user
    $this->actingAs(enrollmentUser('learner'));
    $html = renderEnrollTag('{{ lms_enroll course="free" }}');

    // Expect a form posting to the enroll route with the session's token
    expect($html)->toContain('<form method="POST" action="http://localhost/!/aether-lms/enroll/free"')
        ->and($html)->toContain('name="_token" value="'.csrf_token().'"')
        ->and($html)->toContain('Enroll in free');
});

it('tells an enrolled user they are enrolled, and offers no form', function (): void {
    // Enroll the user, and render the tag
    (new LearnerRecords)->enroll('learner', 'free');
    $this->actingAs(enrollmentUser('learner'));
    $html = renderEnrollTag('{{ lms_enroll course="free" }}');

    // Expect the enrolled note
    expect($html)->toContain('You are enrolled in free')->and($html)->not->toContain('<form');
});

it('offers no enrollment for an open or a closed course', function (string $course, string $note): void {
    // Render the tag for a signed-in user
    $this->actingAs(enrollmentUser('learner'));
    $html = renderEnrollTag("{{ lms_enroll course=\"{$course}\" }}");

    // Expect the course's note and no form
    expect($html)->toContain($note)->and($html)->not->toContain('<form');
})->with([
    'open' => ['open', 'no enrollment is needed'],
    'closed' => ['closed', 'managed by staff'],
]);

it('reads the course from the page it is on', function (): void {
    // Render the tag with the course page's id around it
    $html = renderEnrollTag('{{ lms_enroll }}', ['id' => 'free']);

    // Expect the control for that course
    expect($html)->toContain('to enroll in free');
});

it('gives a pair its values to draw its own control', function (): void {
    // Render a pair for a signed-in user
    $this->actingAs(enrollmentUser('learner'));
    $html = renderEnrollTag('{{ lms_enroll course="free" }}{{ access_mode }}|{{ signed_in ? "in" : "out" }}|{{ can_enroll ? "can" : "cannot" }}|{{ enroll_url }}{{ /lms_enroll }}');

    // Expect the values
    expect(trim($html))->toBe('free|in|can|http://localhost/!/aether-lms/enroll/free');
});

it('renders nothing for a course that is missing or not live, a lesson, or with enrollment off', function (string $course, bool $enabled): void {
    // Save a draft course, and set the feature switch
    enrollmentCourse('draft', 'free', published: false);
    config()->set('aether-lms.features.enrollment', $enabled);

    // Expect nothing rendered
    expect(renderEnrollTag("{{ lms_enroll course=\"{$course}\" }}"))->toBe('');
})->with([
    'a missing course' => ['nothing', true],
    'a draft course' => ['draft', true],
    'a lesson' => ['free-lesson', true],
    'a free course with the feature off' => ['free', false],
]);
