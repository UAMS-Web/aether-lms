<?php

declare(strict_types=1);

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use UAMSWeb\Aether\Lms\Events\CourseCompleted;
use UAMSWeb\Aether\Lms\Events\LearnerEnrolled;
use UAMSWeb\Aether\Lms\Records\Enrollment;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;

/**
 * Enrolling a learner in a course and completing it, through the repository.
 *
 * @command  vendor/bin/pest tests/Integration/Records/EnrollmentRecordsTest.php
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Hold the clock, and record the events instead of dispatching them
    Date::setTestNow('2026-12-24 10:00:00');
    Event::fake([LearnerEnrolled::class, CourseCompleted::class]);
    $this->records = new LearnerRecords;
});

afterEach(function (): void {
    // Release the clock
    Date::setTestNow();
});

it('enrolls a learner once, however often it is asked, and announces it once', function (): void {
    // Enroll the same learner in the same course twice, a minute apart
    $first = $this->records->enroll('user-1', 'course-1');
    Date::setTestNow('2026-12-24 10:01:00');
    $second = $this->records->enroll('user-1', 'course-1');

    // Expect one row, keeping the first date, and one event carrying it
    expect(Enrollment::query()->count())->toBe(1)
        ->and($second->id)->toBe($first->id)
        ->and($second->enrolled_at->toDateTimeString())->toBe('2026-12-24 10:00:00')
        ->and($second->completed_at)->toBeNull();
    Event::assertDispatchedTimes(LearnerEnrolled::class, 1);
    Event::assertDispatched(LearnerEnrolled::class, fn (LearnerEnrolled $event): bool => $event->enrollment->id === $first->id);
});

it('keeps enrollments of other learners and courses apart', function (): void {
    // Enroll two learners in two courses
    $this->records->enroll('user-1', 'course-1');
    $this->records->enroll('user-1', 'course-2');
    $this->records->enroll('user-2', 'course-1');

    // Expect three rows and three events
    expect(Enrollment::query()->count())->toBe(3);
    Event::assertDispatchedTimes(LearnerEnrolled::class, 3);
});

it('refuses a second enrollment row for the same learner and course at the database', function (): void {
    // Insert the same pair twice, past the repository
    $row = ['user_id' => 'user-1', 'course_id' => 'course-1', 'enrolled_at' => Date::now()];
    Enrollment::query()->insert($row);

    // Expect the unique constraint to refuse the second
    expect(fn () => Enrollment::query()->insert($row))->toThrow(UniqueConstraintViolationException::class);
});

it('completes a course once, and announces it once', function (): void {
    // Enroll, then complete the course twice, a minute apart
    $this->records->enroll('user-1', 'course-1');
    Date::setTestNow('2026-12-24 11:00:00');
    $first = $this->records->completeCourse('user-1', 'course-1');
    Date::setTestNow('2026-12-24 11:01:00');
    $second = $this->records->completeCourse('user-1', 'course-1');

    // Expect the first completion date kept, and one event
    expect($first?->completed_at?->toDateTimeString())->toBe('2026-12-24 11:00:00')
        ->and($second?->completed_at?->toDateTimeString())->toBe('2026-12-24 11:00:00');
    Event::assertDispatchedTimes(CourseCompleted::class, 1);
});

it('completes no course a learner is not enrolled in', function (): void {
    // Complete a course with no enrollment
    $result = $this->records->completeCourse('user-1', 'course-1');

    // Expect nothing written and nothing announced
    expect($result)->toBeNull()
        ->and(Enrollment::query()->count())->toBe(0);
    Event::assertNotDispatched(CourseCompleted::class);
});

it("returns a learner's enrollments newest first, and finds one by course", function (): void {
    // Enroll a learner in three courses on three days, and another learner in one
    foreach (['course-a' => '2026-12-01', 'course-c' => '2026-12-03', 'course-b' => '2026-12-02'] as $course => $day) {
        Date::setTestNow("{$day} 09:00:00");
        $this->records->enroll('user-1', $course);
    }
    $this->records->enroll('user-2', 'course-a');

    // Expect the learner's own, latest first, and a lookup by course
    expect($this->records->enrollments('user-1')->pluck('course_id')->all())->toBe(['course-c', 'course-b', 'course-a'])
        ->and($this->records->enrollment('user-1', 'course-b')?->course_id)->toBe('course-b')
        ->and($this->records->enrollment('user-1', 'course-z'))->toBeNull();
});

it('keeps ids that differ only in case apart', function (): void {
    // Enroll three learners whose ids a case-insensitive collation would treat as one
    $this->records->enroll('learner', 'course-1');
    $this->records->enroll('LEARNER', 'course-1');
    $this->records->enroll('Learner', 'course-1');

    // Expect three rows, each read back as its own
    expect(Enrollment::query()->count())->toBe(3)
        ->and($this->records->enrollment('LEARNER', 'course-1')?->user_id)->toBe('LEARNER');
    Event::assertDispatchedTimes(LearnerEnrolled::class, 3);
});
