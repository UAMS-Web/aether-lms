<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use UAMSWeb\Aether\Lms\Structure\CourseOutline;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * A lesson's previous and next lesson, stepped through in the order its course sets,
 * read from saved entries.
 *
 * @command  vendor/bin/pest tests/Integration/Structure/CourseOutlineNavigationTest.php
 */
beforeEach(function (): void {
    // Give this test its own content directory, holding the three collections
    $this->contentDirectory = outlineContent();
    $this->outline = new CourseOutline;
});

afterEach(function (): void {
    // Remove what the test wrote
    File::deleteDirectory($this->contentDirectory);
});

it('steps through lessons in the order the course sets, not the order they were saved', function (): void {
    // Save lessons in one order and list them on the course in another
    outlineEntry(Structure::COURSES, 'course', ['lessons' => ['third', 'first', 'second']]);
    $second = outlineEntry(Structure::LESSONS, 'second', ['course' => 'course']);
    $first = outlineEntry(Structure::LESSONS, 'first', ['course' => 'course']);
    $third = outlineEntry(Structure::LESSONS, 'third', ['course' => 'course']);

    // Expect the course's order
    expect(outlineId($this->outline->previousLesson($third)))->toBeNull()
        ->and(outlineId($this->outline->nextLesson($third)))->toBe('first')
        ->and(outlineId($this->outline->previousLesson($first)))->toBe('third')
        ->and(outlineId($this->outline->nextLesson($first)))->toBe('second')
        ->and(outlineId($this->outline->previousLesson($second)))->toBe('first')
        ->and(outlineId($this->outline->nextLesson($second)))->toBeNull();
});

it('skips unpublished lessons in both directions', function (): void {
    // Save four lessons, the middle two unpublished
    $lessons = outlineCourse(['one', 'two', 'three', 'four'], ['two', 'three']);

    // Expect the published neighbors on either side of the gap
    expect(outlineId($this->outline->nextLesson($lessons['one'])))->toBe('four')
        ->and(outlineId($this->outline->previousLesson($lessons['four'])))->toBe('one');
});

it('steps from an unpublished lesson to its published neighbors', function (): void {
    // Save three lessons, the middle one unpublished
    $lessons = outlineCourse(['one', 'two', 'three'], ['two']);

    // Expect its published neighbors
    expect(outlineId($this->outline->previousLesson($lessons['two'])))->toBe('one')
        ->and(outlineId($this->outline->nextLesson($lessons['two'])))->toBe('three');
});

it('returns no neighbor when every other lesson is unpublished', function (): void {
    // Save three lessons, all but the middle one unpublished
    $lessons = outlineCourse(['one', 'two', 'three'], ['one', 'three']);

    // Expect nothing either way
    expect($this->outline->previousLesson($lessons['two']))->toBeNull()
        ->and($this->outline->nextLesson($lessons['two']))->toBeNull();
});

it('skips a lesson the course lists that does not exist', function (): void {
    // List a missing lesson between two saved ones
    outlineEntry(Structure::COURSES, 'course', ['lessons' => ['one', 'missing', 'two']]);
    $one = outlineEntry(Structure::LESSONS, 'one', ['course' => 'course']);
    $two = outlineEntry(Structure::LESSONS, 'two', ['course' => 'course']);

    // Expect the step to pass over it both ways
    expect(outlineId($this->outline->nextLesson($one)))->toBe('two')
        ->and(outlineId($this->outline->previousLesson($two)))->toBe('one');
});

it('skips a published lesson that is scheduled or expired in a dated collection', function (bool $hideFuture, string $hidden, string $shown): void {
    // Date the lessons, and save a course whose middle lesson falls on the private side of today
    outlineDated(Structure::LESSONS, $hideFuture);
    outlineEntry(Structure::COURSES, 'course', ['lessons' => ['one', 'two', 'three']]);
    $one = outlineDatedEntry(Structure::LESSONS, 'one', ['course' => 'course'], $shown);
    outlineDatedEntry(Structure::LESSONS, 'two', ['course' => 'course'], $hidden);
    $three = outlineDatedEntry(Structure::LESSONS, 'three', ['course' => 'course'], $shown);

    // Expect the step to pass over it both ways
    expect(outlineId($this->outline->nextLesson($one)))->toBe('three')
        ->and(outlineId($this->outline->previousLesson($three)))->toBe('one');
})->with([
    'scheduled' => [true, '2999-01-01', '2000-01-01'],
    'expired' => [false, '2000-01-01', '2999-01-01'],
]);

it('steps over an entry the course lists that is not one of its lessons', function (): void {
    // List a topic and another course's lesson between two of this course's lessons
    outlineEntry(Structure::COURSES, 'course', ['lessons' => ['one', 'topic', 'elsewhere', 'two']]);
    outlineEntry(Structure::COURSES, 'other', ['lessons' => ['elsewhere']]);
    $one = outlineEntry(Structure::LESSONS, 'one', ['course' => 'course']);
    outlineEntry(Structure::TOPICS, 'topic', ['lesson' => 'one']);
    outlineEntry(Structure::LESSONS, 'elsewhere', ['course' => 'other']);
    $two = outlineEntry(Structure::LESSONS, 'two', ['course' => 'course']);

    // Expect the step to pass over both
    expect(outlineId($this->outline->nextLesson($one)))->toBe('two')
        ->and(outlineId($this->outline->previousLesson($two)))->toBe('one');
});

it('counts a lesson listed twice at its first place only, so stepping never loops', function (): void {
    // List one lesson twice, around another, with a fourth after
    outlineEntry(Structure::COURSES, 'course', ['lessons' => ['a', 'b', 'a', 'c']]);
    $a = outlineEntry(Structure::LESSONS, 'a', ['course' => 'course']);
    $b = outlineEntry(Structure::LESSONS, 'b', ['course' => 'course']);
    $c = outlineEntry(Structure::LESSONS, 'c', ['course' => 'course']);

    // Expect the order a, b, c, with the repeat passed over both ways
    expect($this->outline->previousLesson($a))->toBeNull()
        ->and(outlineId($this->outline->nextLesson($a)))->toBe('b')
        ->and(outlineId($this->outline->previousLesson($b)))->toBe('a')
        ->and(outlineId($this->outline->nextLesson($b)))->toBe('c')
        ->and(outlineId($this->outline->previousLesson($c)))->toBe('b');
});
