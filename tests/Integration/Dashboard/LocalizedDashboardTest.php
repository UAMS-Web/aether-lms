<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\Site;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * On a multi-site install the dashboard shows each course, and its next lesson,
 * as the current site has it where that localization is live, and the entry as
 * written otherwise.
 *
 * @command  vendor/bin/pest tests/Integration/Dashboard/LocalizedDashboardTest.php
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Serve two sites, which Statamic serves only in Pro, with the course collections in both
    config(['statamic.system.multisite' => true, 'statamic.editions.pro' => true]);
    Site::setSites([
        'en' => ['name' => 'English', 'url' => '/', 'locale' => 'en_US'],
        'fr' => ['name' => 'French', 'url' => '/fr/', 'locale' => 'fr_FR'],
    ]);
    $this->directory = certificateContent();
    foreach ([Structure::COURSES, Structure::LESSONS] as $handle) {
        $collection = mustBe(StatamicCollection::class, Collection::findByHandle($handle), $handle);
        $collection->sites(['en', 'fr']);
        $collection->save();
    }

    // A course and its lesson, the learner enrolled and not started
    enrollmentCourse('course', 'free');
    $this->learner = certificateLearner('learner', 'Learner');
    app(LearnerRecords::class)->enroll('learner', 'course');
});

afterEach(function (): void {
    (new Filesystem)->deleteDirectory(mustBeString($this->directory, 'the content directory'));
});

/**
 * Save an entry's French localization.
 *
 * @param  string  $id  The entry id.
 * @param  bool  $published  Whether the localization is published.
 */
function localizeForDashboard(string $id, bool $published): void
{
    $localization = mustBe(Entry::class, mustBe(Entry::class, Entries::find($id), $id)->makeLocalization('fr'), "{$id} in French");
    $localization->id("{$id}-fr");
    $localization->set('title', "{$id} (fr)");
    $localization->published($published);
    $localization->save();
}

it("shows the current site's live localizations of the course and its next lesson, and the entries as written otherwise", function (bool $course, bool $lesson, string $expected): void {
    // Localize the course and its lesson, each published or a draft, and view the French site
    localizeForDashboard('course', $course);
    localizeForDashboard('course-lesson', $lesson);
    Site::setCurrent('fr');
    $this->actingAs($this->learner);

    // Expect each localization where it is live, and the origin where it is a draft
    $output = (string) Antlers::parse('{{ lms_dashboard }}{{ courses }}{{ course_id }}|{{ course_title }}|{{ course_url }}|{{ next_lesson_title }}|{{ next_lesson_url }}{{ /courses }}{{ /lms_dashboard }}', [], trusted: true);
    expect($output)->toBe($expected);
})->with([
    'both live' => [true, true, 'course|course (fr)|/fr/lms_courses/course|course-lesson (fr)|/fr/lms_lessons/course-lesson'],
    'lesson a draft' => [true, false, 'course|course (fr)|/fr/lms_courses/course|course-lesson|/lms_lessons/course-lesson'],
    'course a draft' => [false, true, 'course|course|/lms_courses/course|course-lesson|/lms_lessons/course-lesson'],
]);
