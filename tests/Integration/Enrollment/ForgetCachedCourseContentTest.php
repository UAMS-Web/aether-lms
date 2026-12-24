<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\StaticCaching\Cacher;
use Statamic\StaticCaching\Cachers\NullCacher as DisabledCacher;
use UAMSWeb\Aether\Lms\Structure\Structure;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Record what the static cacher is told to forget
    /** @var ArrayObject<int, string> $forgotten */
    $forgotten = new ArrayObject;
    $this->forgotten = $forgotten;
    app()->instance(Cacher::class, new class($forgotten) extends DisabledCacher
    {
        /**
         * @param  ArrayObject<int, string>  $forgotten  Where each forgotten address goes.
         */
        public function __construct(private readonly ArrayObject $forgotten) {}

        /**
         * @param  array<mixed>  $urls  The addresses to forget.
         */
        public function invalidateUrls($urls): void
        {
            foreach ($urls as $url) {
                $this->forgotten[] = is_string($url) ? $url : '';
            }
        }
    });

    $this->directory = enrollmentContent();
});

afterEach(function (): void {
    (new Filesystem)->deleteDirectory(mustBeString($this->directory, 'the content directory'));
});

/**
 * What the cacher was told to forget, sorted.
 *
 * @param  mixed  $forgotten  The record.
 * @return list<string> The addresses.
 */
function forgottenUrls(mixed $forgotten): array
{
    $urls = array_values(mustBe(ArrayObject::class, $forgotten, 'the record')->getArrayCopy());
    sort($urls);

    return array_values(array_filter($urls, is_string(...)));
}

it('forgets the cached lesson and topic pages of a course when the course is saved', function (): void {
    // Save a course with its lesson and topic, and another course alongside
    enrollmentCourse('free', 'open');
    enrollmentCourse('other', 'open');
    $this->forgotten->exchangeArray([]);

    // Change the course's access mode
    $course = mustBe(Entry::class, Entries::find('free'), 'free');
    $course->set('access_mode', 'free');
    $course->save();

    // Expect its lesson and topic pages forgotten, and the other course's left alone
    expect(forgottenUrls($this->forgotten))->toBe([
        'http://localhost/lms_lessons/free-lesson',
        'http://localhost/lms_topics/free-topic',
    ]);
});

it('forgets nothing when a lesson or topic is saved, as Statamic forgets those itself', function (): void {
    // Save a course, and a stray lesson that names the course's lesson as its course
    enrollmentCourse('free', 'free');
    outlineEntry(Structure::LESSONS, 'stray', ['course' => 'free-lesson']);
    $this->forgotten->exchangeArray([]);

    // Save the course's lesson again
    mustBe(Entry::class, Entries::find('free-lesson'), 'free-lesson')->save();

    // Expect nothing forgotten by the add-on
    expect(forgottenUrls($this->forgotten))->toBe([]);
});

it('forgets nothing for a course with no lessons', function (): void {
    // Save a course no lesson names
    $this->forgotten->exchangeArray([]);
    outlineEntry(Structure::COURSES, 'empty', ['access_mode' => 'free']);

    // Expect nothing forgotten
    expect(forgottenUrls($this->forgotten))->toBe([]);
});
