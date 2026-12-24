<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection;
use Statamic\Facades\Site;
use UAMSWeb\Aether\Lms\Enrollment\CourseAccess;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;
use UAMSWeb\Aether\Lms\Structure\Structure;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Serve two sites, which Statamic serves only in Pro, and give the three collections both, routed in each
    config(['statamic.system.multisite' => true, 'statamic.editions.pro' => true]);
    Site::setSites([
        'en' => ['name' => 'English', 'url' => '/', 'locale' => 'en_US'],
        'fr' => ['name' => 'French', 'url' => '/fr/', 'locale' => 'fr_FR'],
    ]);
    $this->directory = enrollmentContent();
    foreach (array_keys(Structure::COLLECTIONS) as $handle) {
        $collection = mustBe(StatamicCollection::class, Collection::findByHandle($handle), $handle);
        $collection->sites(['en', 'fr']);
        $collection->routes("/{$handle}/{slug}");
        $collection->save();
    }

    // Save a free course in English and localize the course, its lesson and its topic into French
    enrollmentCourse('free', 'free');
    foreach (['free', 'free-lesson', 'free-topic'] as $id) {
        $origin = mustBe(Entry::class, Statamic\Facades\Entry::find($id), $id);
        $localization = mustBe(Entry::class, $origin->makeLocalization('fr'), "{$id} in French");
        $localization->id("{$id}-fr");
        $localization->slug($id);
        $localization->published(true);
        $localization->save();
    }
});

afterEach(function (): void {
    (new Filesystem)->deleteDirectory(mustBeString($this->directory, 'the content directory'));
});

it("reads a localized course's access mode from the course it localizes", function (): void {
    // Expect the French course free, as the English one is
    $french = mustBe(Entry::class, Statamic\Facades\Entry::find('free-fr'), 'free-fr');
    expect(app(CourseAccess::class)->mode($french))->toBe('free');
});

it('resolves a localized lesson and topic to the course itself, not its localization', function (): void {
    // Expect both French pages to answer to the English course
    $access = app(CourseAccess::class);
    foreach (['free-lesson-fr', 'free-topic-fr'] as $id) {
        $entry = mustBe(Entry::class, Statamic\Facades\Entry::find($id), $id);
        expect(outlineId($access->courseFor($entry)))->toBe('free');
    }
});

it('resolves a lesson that names a localized course to the course itself', function (): void {
    // Save a lesson whose course is the French course
    $lesson = outlineEntry(Structure::LESSONS, 'french-only', ['course' => 'free-fr']);

    // Expect the English course, whose id the enrollments carry
    expect(outlineId(app(CourseAccess::class)->courseFor($lesson)))->toBe('free');
});

it('refuses a localized lesson to a visitor, and shows it to a user enrolled from the localized course page', function (): void {
    // Expect the French lesson and topic refused to a visitor
    $this->get('/fr/lms_lessons/free-lesson')->assertForbidden();
    $this->get('/fr/lms_topics/free-topic')->assertForbidden();

    // Enroll from the French course
    $this->actingAs(enrollmentUser('learner'));
    $this->post('/!/aether-lms/enroll/free-fr')->assertRedirect();

    // Expect the enrollment recorded once, against the course itself, and both French pages shown
    expect(app(LearnerRecords::class)->enrollments('learner')->pluck('course_id')->all())->toBe(['free']);
    $this->get('/fr/lms_lessons/free-lesson')->assertOk();
    $this->get('/fr/lms_topics/free-topic')->assertOk();
});

it("does not find a lesson whose course is a draft where it was written, though published in the lesson's site", function (): void {
    // Write an open course in French as a draft, publish its English localization, and save an English lesson in it
    $course = mustBe(Entry::class, Statamic\Facades\Entry::make(), 'course');
    $course->collection(Structure::COURSES);
    $course->locale('fr');
    $course->id('drafted');
    $course->slug('drafted');
    $course->published(false);
    $course->data(['title' => 'Drafted', 'access_mode' => 'open', 'lessons' => ['drafted-lesson']]);
    $course->save();

    $english = mustBe(Entry::class, $course->makeLocalization('en'), 'drafted in English');
    $english->id('drafted-en');
    $english->published(true);
    $english->save();
    outlineEntry(Structure::LESSONS, 'drafted-lesson', ['course' => 'drafted']);

    // Expect the lesson not found, as its course is unpublished
    $this->get('/lms_lessons/drafted-lesson')->assertNotFound();
});

it("lists only the current site's courses in the course list block", function (): void {
    // Render the course list in each site
    $list = fn (): string => (string) Antlers::parse('{{ lms_course_list }}{{ courses }}{{ id }}|{{ url }},{{ /courses }}{{ /lms_course_list }}', [], trusted: true);
    $english = $list();
    Site::setCurrent('fr');
    $french = $list();

    // Expect each site's own entry of the course, once
    expect($english)->toBe('free|/lms_courses/free,')
        ->and($french)->toBe('free-fr|/fr/lms_courses/free,');
});
