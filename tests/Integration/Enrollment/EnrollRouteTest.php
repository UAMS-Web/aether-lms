<?php

declare(strict_types=1);

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use UAMSWeb\Aether\Lms\Events\LearnerEnrolled;
use UAMSWeb\Aether\Lms\Records\Enrollment;

/**
 * `POST /!/aether-lms/enroll/{course}` enrolls the signed-in user by the course's
 * access mode, behind the CSRF check and a rate limit.
 *
 * @command  vendor/bin/pest tests/Integration/Enrollment/EnrollRouteTest.php
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Give the test its content, with one course of each access mode, and record the enroll events
    $this->directory = enrollmentContent();
    foreach (['open', 'free', 'closed'] as $mode) {
        enrollmentCourse($mode, $mode);
    }
    Event::fake([LearnerEnrolled::class]);
});

afterEach(function (): void {
    // Remove the test's content
    (new Filesystem)->deleteDirectory($this->directory);
});

it('sends a visitor to sign in and back to the course, enrolling nobody', function (string $mode): void {
    // Ask to enroll without signing in
    $response = $this->post("/!/aether-lms/enroll/{$mode}");

    // Expect a redirect to the sign-in page naming the course, and no enrollment
    $response->assertRedirect("/login?redirect=%2Flms_courses%2F{$mode}");

    expect(Enrollment::query()->count())->toBe(0);
    Event::assertNotDispatched(LearnerEnrolled::class);
})->with(['open', 'free', 'closed']);

it('enrolls a signed-in user in a free course once, and returns them to it', function (): void {
    // Ask to enroll twice
    $this->actingAs(enrollmentUser('learner'));
    $first = $this->post('/!/aether-lms/enroll/free');
    $second = $this->post('/!/aether-lms/enroll/free');

    // Expect one enrollment, one event, and both requests sent to the course
    $first->assertRedirect('/lms_courses/free');
    $second->assertRedirect('/lms_courses/free');
    expect(Enrollment::query()->pluck('course_id', 'user_id')->all())->toBe(['learner' => 'free']);
    Event::assertDispatchedTimes(LearnerEnrolled::class, 1);
});

it('refuses self-enrollment in a closed course with the explanation', function (): void {
    // Ask to enroll in a closed course
    $this->actingAs(enrollmentUser('learner'));
    $response = $this->post('/!/aether-lms/enroll/closed');

    // Expect a refusal that says why, and no enrollment
    $response->assertForbidden()->assertSee('Only learners enrolled by staff');
    expect(Enrollment::query()->count())->toBe(0);
});

it('enrolls nobody in an open course, which needs no enrollment', function (): void {
    // Ask to enroll in an open course
    $this->actingAs(enrollmentUser('learner'));
    $response = $this->post('/!/aether-lms/enroll/open');

    // Expect a return to the course and no enrollment
    $response->assertRedirect('/lms_courses/open');

    expect(Enrollment::query()->count())->toBe(0);
});

it('finds no course that is missing, not live or not a course, and none when enrollment is off', function (string $course, bool $enabled): void {
    // Save a draft course, and set the feature switch
    enrollmentCourse('draft', 'free', published: false);
    config()->set('aether-lms.features.enrollment', $enabled);

    // Ask to enroll
    $this->actingAs(enrollmentUser('learner'));
    $response = $this->post("/!/aether-lms/enroll/{$course}");

    // Expect not found and no enrollment
    $response->assertNotFound();

    expect(Enrollment::query()->count())->toBe(0);
})->with([
    'a missing course' => ['nothing', true],
    'a draft course' => ['draft', true],
    'a lesson' => ['free-lesson', true],
    'a free course with the feature off' => ['free', false],
]);

it("refuses a request without the session's CSRF token, and accepts one with it", function (): void {
    // Run the CSRF check as it runs outside tests, where it skips nothing
    app()->bind(PreventRequestForgery::class, fn (Application $app): PreventRequestForgery => new class($app, $app->make(Encrypter::class)) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });
    $this->actingAs(enrollmentUser('learner'));

    // Post without a token, then with the session's token
    $refused = $this->post('/!/aether-lms/enroll/free');
    $accepted = $this->withSession(['_token' => 'session-token'])->post('/!/aether-lms/enroll/free', ['_token' => 'session-token']);

    // Expect the first refused as an expired page and nothing enrolled by it, and the second to enroll
    $refused->assertStatus(419);
    $accepted->assertRedirect('/lms_courses/free');
    expect(Enrollment::query()->count())->toBe(1);
});

it('limits how often one user may ask to enroll', function (): void {
    // Allow two requests a minute
    config()->set('aether-lms.enrollment.attempts_per_minute', 2);
    $this->actingAs(enrollmentUser('learner'));

    // Ask three times
    $statuses = array_map(fn (): int => $this->post('/!/aether-lms/enroll/free')->getStatusCode(), [1, 2, 3]);

    // Expect the third refused as too many requests
    expect($statuses)->toBe([302, 302, 429]);
});

it("counts each user's requests apart", function (): void {
    // Allow one request a minute, and spend it as one user
    config()->set('aether-lms.enrollment.attempts_per_minute', 1);
    $this->actingAs(enrollmentUser('first'));
    $this->post('/!/aether-lms/enroll/free');

    // Ask as another user
    $this->actingAs(enrollmentUser('second'));
    $response = $this->post('/!/aether-lms/enroll/free');

    // Expect the second user served
    $response->assertRedirect('/lms_courses/free');
});
