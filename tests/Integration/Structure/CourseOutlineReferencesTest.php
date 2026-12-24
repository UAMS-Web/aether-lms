<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use UAMSWeb\Aether\Lms\Structure\CourseOutline;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * A lesson's course and a topic's lesson, read from saved entries.
 *
 * @command  vendor/bin/pest tests/Integration/Structure/CourseOutlineReferencesTest.php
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

it("resolves a lesson's course", function (): void {
    // Save a course with one lesson
    $lessons = outlineCourse(['only']);

    // Expect the course
    expect(outlineId($this->outline->courseOf($lessons['only'])))->toBe('course');
});

it('resolves a course stored as a list, as an entries field without a limit stores it', function (): void {
    // Save a lesson whose course value is a one-item list
    outlineEntry(Structure::COURSES, 'course', ['lessons' => ['listed']]);
    $lesson = outlineEntry(Structure::LESSONS, 'listed', ['course' => ['course']]);

    // Expect the course and the lesson's place in it
    expect(outlineId($this->outline->courseOf($lesson)))->toBe('course')
        ->and(outlineId($this->outline->nextLesson($lesson)))->toBeNull();
});

it('gives an orphaned lesson no course and no neighbors', function (): void {
    // Save a course with lessons, and a lesson that names no course
    outlineCourse(['one', 'two']);
    $orphan = outlineEntry(Structure::LESSONS, 'orphan');

    // Expect no course and nothing to step to
    expect($this->outline->courseOf($orphan))->toBeNull()
        ->and($this->outline->previousLesson($orphan))->toBeNull()
        ->and($this->outline->nextLesson($orphan))->toBeNull();
});

it('gives a lesson its course names but does not list no neighbors', function (): void {
    // Save a course listing two lessons, and a third that names the course without being listed
    outlineCourse(['one', 'two']);
    $unlisted = outlineEntry(Structure::LESSONS, 'unlisted', ['course' => 'course']);

    // Expect the course, but nothing to step to
    expect(outlineId($this->outline->courseOf($unlisted)))->toBe('course')
        ->and($this->outline->previousLesson($unlisted))->toBeNull()
        ->and($this->outline->nextLesson($unlisted))->toBeNull();
});

it('gives a lesson whose course is unpublished or missing no course and no neighbors', function (bool $courseExists): void {
    // Save a lesson naming a course that is unpublished, or that does not exist
    if ($courseExists) {
        outlineEntry(Structure::COURSES, 'course', ['lessons' => ['one', 'two']], published: false);
    }
    $one = outlineEntry(Structure::LESSONS, 'one', ['course' => 'course']);
    outlineEntry(Structure::LESSONS, 'two', ['course' => 'course']);

    // Expect neither the course nor a neighbor
    expect($this->outline->courseOf($one))->toBeNull()
        ->and($this->outline->nextLesson($one))->toBeNull();
})->with(['unpublished course' => true, 'missing course' => false]);

it("resolves a topic's published lesson", function (): void {
    // Save a lesson and a topic naming it
    outlineCourse(['lesson']);
    $topic = outlineEntry(Structure::TOPICS, 'topic', ['lesson' => 'lesson']);

    // Expect the lesson
    expect(outlineId($this->outline->lessonOf($topic)))->toBe('lesson');
});

it('gives a topic no lesson when its lesson is unpublished, missing or unset', function (?string $reference, bool $lessonPublished): void {
    // Save the lesson, unpublished where asked, and a topic naming the reference, or nothing
    outlineCourse(['lesson'], $lessonPublished ? [] : ['lesson']);
    $topic = outlineEntry(Structure::TOPICS, 'topic', $reference === null ? [] : ['lesson' => $reference]);

    // Expect no lesson
    expect($this->outline->lessonOf($topic))->toBeNull();
})->with([
    'unpublished lesson' => ['lesson', false],
    'missing lesson' => ['missing', true],
    'no lesson set' => [null, true],
    'empty lesson value' => ['', true],
]);

it('gives a lesson whose course is scheduled no course', function (): void {
    // Date the courses with future dates private, and save a lesson naming a future course
    outlineDated(Structure::COURSES, true);
    outlineDatedEntry(Structure::COURSES, 'course', ['lessons' => ['one', 'two']], '2999-01-01');
    $one = outlineEntry(Structure::LESSONS, 'one', ['course' => 'course']);
    outlineEntry(Structure::LESSONS, 'two', ['course' => 'course']);

    // Expect neither the course nor a neighbor
    expect($this->outline->courseOf($one))->toBeNull()
        ->and($this->outline->nextLesson($one))->toBeNull();
});

it('gives no course or lesson when a reference names an entry of another collection', function (): void {
    // Save a lesson whose course names a lesson, and a topic whose lesson names a course
    outlineCourse(['one']);
    $misfiled = outlineEntry(Structure::LESSONS, 'misfiled', ['course' => 'one']);
    $topic = outlineEntry(Structure::TOPICS, 'topic', ['lesson' => 'course']);

    // Expect neither resolved
    expect($this->outline->courseOf($misfiled))->toBeNull()
        ->and($this->outline->lessonOf($topic))->toBeNull();
});
