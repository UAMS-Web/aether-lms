<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as Entries;
use UAMSWeb\Aether\Lms\Structure\CourseOutline;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * A lesson's course, previous and next lesson, and a topic's lesson, read from
 * saved entries.
 *
 * @command  vendor/bin/pest tests/Integration/Structure/CourseOutlineTest.php
 */
beforeEach(function (): void {
    // Give this test its own content directory
    $this->contentDirectory = isolateContent();

    // Create the three collections
    foreach (Structure::COLLECTIONS as $handle => $title) {
        $collection = mustBe(StatamicCollection::class, Collection::make($handle), "collection {$handle}");
        $collection->title($title);
        $collection->save();
    }

    $this->outline = new CourseOutline;
});

afterEach(function (): void {
    // Remove what the test wrote
    File::deleteDirectory($this->contentDirectory);
});

/**
 * Save an entry in a collection.
 *
 * @param  string  $collection  The collection handle.
 * @param  string  $id  The entry id, also its slug.
 * @param  array<string, mixed>  $data  The entry's field values.
 * @param  bool  $published  Whether the entry is published.
 * @return Entry The saved entry.
 */
function outlineEntry(string $collection, string $id, array $data = [], bool $published = true): Entry
{
    $entry = mustBe(Entry::class, Entries::make(), 'entry');
    $entry->collection($collection);
    $entry->id($id);
    $entry->slug($id);
    $entry->published($published);
    $entry->data(['title' => $id] + $data);
    $entry->save();

    return $entry;
}

/**
 * Save a course listing lessons in order, and those lessons naming it.
 *
 * @param  list<string>  $lessons  The lesson ids, in course order.
 * @param  list<string>  $unpublished  The lesson ids to save unpublished.
 * @return array<string, Entry> The lessons by id.
 */
function outlineCourse(array $lessons, array $unpublished = []): array
{
    outlineEntry(Structure::COURSES, 'course', ['lessons' => $lessons]);

    $saved = [];
    foreach ($lessons as $id) {
        $saved[$id] = outlineEntry(Structure::LESSONS, $id, ['course' => 'course'], ! in_array($id, $unpublished, true));
    }

    return $saved;
}

/**
 * The id of an entry, or null.
 *
 * @param  ?Entry  $entry  The entry.
 * @return ?string Its id.
 */
function outlineId(?Entry $entry): ?string
{
    return $entry instanceof Entry ? mustBeString($entry->id(), 'entry id') : null;
}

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
