<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\Site;
use UAMSWeb\Aether\Lms\Structure\CourseOutline;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * On a two-site install, a localized lesson steps through the origin course's
 * order and gets its neighbors and course in its own site.
 *
 * @command  vendor/bin/pest tests/Integration/Structure/CourseOutlineLocalizationTest.php
 */
beforeEach(function (): void {
    // Serve two sites, which Statamic serves only in Pro, and give the three collections both
    config(['statamic.system.multisite' => true, 'statamic.editions.pro' => true]);
    Site::setSites([
        'en' => ['name' => 'English', 'url' => '/', 'locale' => 'en_US'],
        'fr' => ['name' => 'French', 'url' => '/fr/', 'locale' => 'fr_FR'],
    ]);
    $this->contentDirectory = outlineContent();
    foreach (array_keys(Structure::COLLECTIONS) as $handle) {
        $collection = mustBe(StatamicCollection::class, Collection::findByHandle($handle), $handle);
        $collection->sites(['en', 'fr']);
        $collection->save();
    }
    $this->outline = new CourseOutline;

    // Save a course of three lessons in English
    outlineCourse(['one', 'two', 'three']);
});

afterEach(function (): void {
    File::deleteDirectory(mustBeString($this->contentDirectory, 'the content directory'));
});

/**
 * Localize a saved entry into French, as `<id>-fr`.
 *
 * @param  string  $id  The origin entry's id.
 * @param  bool  $published  Whether the localization is published.
 * @return Entry The localization.
 */
function localizeInFrench(string $id, bool $published = true): Entry
{
    $origin = mustBe(Entry::class, Entries::find($id), $id);
    $localization = mustBe(Entry::class, $origin->makeLocalization('fr'), "{$id} in French");
    $localization->id("{$id}-fr");
    $localization->slug($id);
    $localization->published($published);
    $localization->save();

    return $localization;
}

it('gives a localized lesson its neighbors and course in its own site', function (): void {
    // Localize the course and every lesson
    localizeInFrench('course');
    foreach (['one', 'two', 'three'] as $id) {
        localizeInFrench($id);
    }
    $two = mustBe(Entry::class, Entries::find('two-fr'), 'two-fr');

    // Expect the French neighbors and the French course
    expect(outlineId($this->outline->previousLesson($two)))->toBe('one-fr')
        ->and(outlineId($this->outline->nextLesson($two)))->toBe('three-fr')
        ->and(outlineId($this->outline->courseOf($two)))->toBe('course-fr');
});

it('falls back to the origin lesson and course where the site has no localization', function (): void {
    // Localize only the middle lesson
    $two = localizeInFrench('two');

    // Expect the English neighbors and course
    expect(outlineId($this->outline->previousLesson($two)))->toBe('one')
        ->and(outlineId($this->outline->nextLesson($two)))->toBe('three')
        ->and(outlineId($this->outline->courseOf($two)))->toBe('course');
});

it('steps to an origin lesson the site lacks, in a course the site has localized', function (): void {
    // Localize the course and the first and last lessons, leaving the middle one English only
    localizeInFrench('course');
    $one = localizeInFrench('one');
    $three = localizeInFrench('three');

    // Expect the English middle lesson as the neighbor both ways
    expect(outlineId($this->outline->nextLesson($one)))->toBe('two')
        ->and(outlineId($this->outline->previousLesson($three)))->toBe('two');
});

it("follows the origin course's order, not an order a localization of the course stores", function (): void {
    // Localize the course with the lessons reversed, and every lesson
    $course = localizeInFrench('course');
    $course->set('lessons', ['three', 'two', 'one']);
    $course->save();
    foreach (['one', 'two', 'three'] as $id) {
        localizeInFrench($id);
    }

    // Expect the English order from the French first lesson
    $one = mustBe(Entry::class, Entries::find('one-fr'), 'one-fr');
    expect($this->outline->previousLesson($one))->toBeNull()
        ->and(outlineId($this->outline->nextLesson($one)))->toBe('two-fr');
});

it('skips a lesson whose localization in the site is unpublished', function (): void {
    // Localize every lesson, the middle one unpublished
    localizeInFrench('one');
    localizeInFrench('two', published: false);
    localizeInFrench('three');
    $one = mustBe(Entry::class, Entries::find('one-fr'), 'one-fr');

    // Expect the step to pass over the unpublished localization
    expect(outlineId($this->outline->nextLesson($one)))->toBe('three-fr');
});

it('gives a localized topic its lesson in its own site', function (): void {
    // Save a topic of the second lesson, and localize both
    outlineEntry(Structure::TOPICS, 'topic', ['lesson' => 'two']);
    localizeInFrench('two');
    $topic = localizeInFrench('topic');

    // Expect the French lesson
    expect(outlineId($this->outline->lessonOf($topic)))->toBe('two-fr');
});

it('gives a lesson no course or neighbors when its site holds an unpublished localization of the course', function (): void {
    // Localize every lesson, and the course as a draft
    localizeInFrench('course', published: false);
    foreach (['one', 'two', 'three'] as $id) {
        localizeInFrench($id);
    }
    $two = mustBe(Entry::class, Entries::find('two-fr'), 'two-fr');

    // Expect no course and no neighbors, rather than the English course's
    expect($this->outline->courseOf($two))->toBeNull()
        ->and($this->outline->previousLesson($two))->toBeNull()
        ->and($this->outline->nextLesson($two))->toBeNull();
});
