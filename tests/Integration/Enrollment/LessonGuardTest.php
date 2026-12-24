<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Statamic\Auth\File\User;
use UAMSWeb\Aether\Lms\Enrollment\EnrollmentGuard;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;

/**
 * A lesson or topic page is shown or refused by its course's access mode, for a
 * visitor, a signed-in user who is not enrolled, an enrolled user and staff.
 *
 * @command  vendor/bin/pest tests/Integration/Enrollment/LessonGuardTest.php
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Give the test its content, with one course of each access mode
    $this->directory = enrollmentContent();
    foreach (['open', 'free', 'closed'] as $mode) {
        enrollmentCourse($mode, $mode);
    }

    // Enroll one learner in each course
    foreach (['open', 'free', 'closed'] as $course) {
        (new LearnerRecords)->enroll('enrolled', $course);
    }
});

afterEach(function (): void {
    // Remove the test's content
    (new Filesystem)->deleteDirectory($this->directory);
});

it('shows or refuses a lesson and a topic by access mode and who is asking', function (string $mode, ?string $who, bool $shown): void {
    // Sign in as the user, or stay a visitor
    if ($who !== null) {
        $this->actingAs(enrollmentUser($who, $who === 'staff'));
    }

    // Request the course's lesson and topic
    foreach (["/lms_lessons/{$mode}-lesson", "/lms_topics/{$mode}-topic"] as $url) {
        $response = $this->get($url);

        // Expect the content for one who may view it, and the explanation for anyone else
        if ($shown) {
            $response->assertOk()->assertSee('Lesson content: '.basename($url));
        } else {
            $response->assertForbidden()
                ->assertSee("This lesson is part of {$mode}")
                ->assertDontSee('Lesson content:');
        }
    }
})->with([
    'open, visitor' => ['open', null, true],
    'open, not enrolled' => ['open', 'learner', true],
    'open, enrolled' => ['open', 'enrolled', true],
    'free, visitor' => ['free', null, false],
    'free, not enrolled' => ['free', 'learner', false],
    'free, enrolled' => ['free', 'enrolled', true],
    'free, staff' => ['free', 'staff', true],
    'closed, visitor' => ['closed', null, false],
    'closed, not enrolled' => ['closed', 'learner', false],
    'closed, enrolled' => ['closed', 'enrolled', true],
    'closed, staff' => ['closed', 'staff', true],
]);

it('shows a closed lesson to a user who may view course entries in the Control Panel, and not for another permission', function (string $permission, int $status): void {
    // Sign in as a user who holds one permission and is not a super user
    $user = new class extends User
    {
        public string $granted = '';

        public function hasPermission(mixed $permission): bool
        {
            return $permission === $this->granted;
        }
    };
    $user->id('staff');
    $user->email('staff@example.test');
    $user->granted = $permission;
    $this->actingAs($user);

    // Expect the lesson shown only for the course permission
    $this->get('/lms_lessons/closed-lesson')->assertStatus($status);
})->with([
    'view course entries' => ['view lms_courses entries', 200],
    'view lesson entries' => ['view lms_lessons entries', 403],
]);

it('tells a visitor to sign in and a signed-in user to enroll, on the explanation for a free course', function (): void {
    // Request a free lesson as a visitor, then as a signed-in user
    $visitor = $this->get('/lms_lessons/free-lesson');
    $this->actingAs(enrollmentUser('learner'));
    $learner = $this->get('/lms_lessons/free-lesson');

    // Expect a sign-in link back to the course for the visitor, and the enroll form for the user
    $visitor->assertSee('Sign in and enroll')->assertSee('/login?redirect=%2Flms_courses%2Ffree', false);
    $learner->assertSee('Enroll in the course')->assertSee('action="http://localhost/!/aether-lms/enroll/free"', false);
});

it('says only staff enroll learners, on the explanation for a closed course', function (): void {
    // Request a closed lesson as a signed-in user
    $this->actingAs(enrollmentUser('learner'));
    $response = $this->get('/lms_lessons/closed-lesson');

    // Expect the staff note and no enroll form
    $response->assertSee('Only learners enrolled by staff')->assertDontSee('<form', false);
});

it('marks a lesson of a course that is not open uncacheable, shown or refused, and leaves an open one alone', function (): void {
    // Request an open lesson, a refused free lesson and a shown free lesson
    $open = $this->get('/lms_lessons/open-lesson');
    $refused = $this->get('/lms_lessons/free-lesson');
    $this->actingAs(enrollmentUser('enrolled'));
    $shown = $this->get('/lms_lessons/free-lesson');

    // Expect the static cache told to skip both free responses, and not the open one
    expect($open->headers->has(EnrollmentGuard::UNCACHEABLE))->toBeFalse()
        ->and($refused->headers->get(EnrollmentGuard::UNCACHEABLE))->toBe('true')
        ->and($shown->headers->get(EnrollmentGuard::UNCACHEABLE))->toBe('true')
        ->and($shown->headers->get('Cache-Control'))->toContain('no-store');
});

it('refuses a lesson or topic whose course is not live, whatever its mode', function (): void {
    // Save a free course as a draft, with a lesson and topic that are published
    enrollmentCourse('draft', 'free', published: false);

    // Expect neither page found, even for a signed-in user
    $this->actingAs(enrollmentUser('learner'));
    $this->get('/lms_lessons/draft-lesson')->assertNotFound();
    $this->get('/lms_topics/draft-topic')->assertNotFound();
});

it('treats a course with no access mode as open and one with an unknown mode as closed', function (): void {
    // Save a course with no mode and one with a mode the add-on does not know
    enrollmentCourse('unset', null);
    enrollmentCourse('unknown', 'members-only');

    // Expect the first shown to a visitor, and the second refused
    $this->get('/lms_lessons/unset-lesson')->assertOk();
    $this->get('/lms_lessons/unknown-lesson')->assertForbidden();
});

it('leaves every lesson alone when enrollment is switched off', function (): void {
    // Switch the feature off
    config()->set('aether-lms.features.enrollment', false);

    // Expect a free lesson shown to a visitor, as any other page
    $this->get('/lms_lessons/free-lesson')->assertOk()->assertSee('Lesson content: free-lesson');
});

it('leaves a course page alone, so it can carry the enroll control', function (): void {
    // Expect a free course's own page shown to a visitor
    $this->get('/lms_courses/free')->assertOk()->assertSee('Lesson content: free');
});
