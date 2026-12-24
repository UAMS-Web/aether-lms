<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\ServiceProvider as LaravelServiceProvider;
use Illuminate\Testing\TestResponse;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection;
use Symfony\Component\HttpFoundation\Response;
use UAMSWeb\Aether\Lms\Enrollment\EnrollmentGuard;
use UAMSWeb\Aether\Lms\Features;
use UAMSWeb\Aether\Lms\Quizzes\Quizzes;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;
use UAMSWeb\Aether\Lms\ServiceProvider;
use UAMSWeb\Aether\Lms\Structure\Structure;
use UAMSWeb\Aether\Lms\Tags\LmsStyles;
use UAMSWeb\Aether\Lms\Views\Stylesheet;
use UAMSWeb\Aether\Lms\Views\StylesheetController;

/**
 * The add-on's course, lesson and topic templates, the locked and not-enrolled
 * pages, the `lms_outline` and `lms_styles` tags, and the stylesheet they link,
 * with its keyboard focus ring.
 *
 * @command  vendor/bin/pest tests/Integration/Views/CourseViewsTest.php
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    // A free, linear course of three lessons, the second with two topics and a quiz, each collection rendering the add-on's template
    $this->directory = enrollmentContent();
    foreach (Structure::TEMPLATES as $handle => $template) {
        $collection = mustBe(StatamicCollection::class, Collection::findByHandle($handle), "collection {$handle}");
        $collection->template($template);
        $collection->save();
    }

    $quizzes = mustBe(StatamicCollection::class, Collection::make(Quizzes::COLLECTION), 'quiz collection');
    $quizzes->save();
    outlineEntry(Structure::COURSES, 'course', ['access_mode' => 'free', 'linear_progression' => true, 'summary' => 'Learn the <basics>.', 'lessons' => ['one', 'two', 'three']]);
    outlineEntry(Structure::LESSONS, 'one', ['course' => 'course']);
    outlineEntry(Structure::LESSONS, 'two', ['course' => 'course', 'topics' => ['first', 'second']]);
    outlineEntry(Structure::LESSONS, 'three', ['course' => 'course']);
    outlineEntry(Structure::TOPICS, 'first', ['lesson' => 'two']);
    outlineEntry(Structure::TOPICS, 'second', ['lesson' => 'two']);
    outlineEntry(Quizzes::COLLECTION, 'check', ['title' => 'Check', 'owner' => 'two', 'pass_percent' => 80, 'questions' => [
        ['id' => 'q1', 'type' => 'choice', 'enabled' => true, 'question' => 'Pick', 'question_fieldtype' => 'radio', 'weighted_score_query' => false, 'options' => [
            ['id' => 'a', 'is_correct' => true, 'label' => 'Right'],
            ['id' => 'b', 'is_correct' => false, 'label' => 'Wrong'],
        ]],
    ]]);
    certificateRetitle('course', 'Course "One" <b>');
    certificateRetitle('one', 'Lesson <one>');
    certificateRetitle('two', 'Lesson two');
    certificateRetitle('three', 'Lesson three');
    certificateRetitle('first', 'Topic first');
    certificateRetitle('second', 'Topic second');

    // A learner enrolled in it, who has completed the first lesson
    app(LearnerRecords::class)->enroll('learner', 'course');
    app(LearnerRecords::class)->completeLesson('learner', 'one');
});

afterEach(function (): void {
    (new Filesystem)->deleteDirectory(mustBeString($this->directory, 'the content directory'));
});

/**
 * The response's markup.
 *
 * @param  TestResponse<Response>  $response  A page.
 * @return string Its body.
 */
function viewsBody(TestResponse $response): string
{
    return mustBeString($response->getContent(), 'the page');
}

it("draws the course page with one heading, the learner's marks and the lessons in order", function (): void {
    $this->actingAs(enrollmentUser('learner'));

    $page = viewsBody($this->get('/lms_courses/course')->assertOk());

    // Expect one level-one heading, the escaped title, summary and progress, and the stylesheet linked once
    expect(substr_count($page, '<h1'))->toBe(1)
        ->and($page)->toContain('<h1>Course &quot;One&quot; &lt;b&gt;</h1>')
        ->and($page)->toContain('Learn the &lt;basics&gt;.')
        ->and($page)->toContain('1 of 3 lessons complete')
        ->and($page)->toContain('value="33" aria-label="Course progress">33%</progress>')
        ->and(substr_count($page, '<link rel="stylesheet" href="'.e(Stylesheet::url()).'">'))->toBe(1)
        ->and($page)->not->toContain('<b>')
        ->and($page)->not->toContain('<one>');

    // Expect the lessons in course order, the first complete, the second open, the third locked, and the topics under the second
    preg_match_all('/<li class="lms-outline__lesson">.*?<\/li>\s*(?=<li class="lms-outline__lesson">|<\/ol>)/s', $page, $lessons);
    expect($lessons[0])->toHaveCount(3)
        ->and($lessons[0][0])->toContain('lms-outline__item--completed')->toContain('href="/lms_lessons/one">Lesson &lt;one&gt;</a>')->toContain('(complete)')
        ->and($lessons[0][1])->not->toContain('lms-outline__item--completed')->not->toContain('lms-outline__item--locked')->toContain('(not complete)')
        ->and($lessons[0][1])->toContain('href="/lms_topics/first">Topic first</a>')->toContain('href="/lms_topics/second">Topic second</a>')
        ->and($lessons[0][2])->toContain('lms-outline__item--locked')->toContain('(locked: finish the lessons before it first)');
});

it("marks a locked lesson's topics locked too, and nothing complete or locked while progress is off", function (): void {
    // A second learner, enrolled with nothing complete, for whom the second lesson is locked
    app(LearnerRecords::class)->enroll('beginner', 'course');
    $this->actingAs(enrollmentUser('beginner'));

    $page = viewsBody($this->get('/lms_courses/course')->assertOk());

    // Expect the second lesson's topics drawn locked, as their lesson is
    preg_match_all('/<li class="lms-outline__item[^"]*">\s*<span class="lms-outline__mark" aria-hidden="true">[^<]*<\/span>\s*<a href="\/lms_topics\/[a-z]+">/', $page, $topics);
    expect($topics[0])->toHaveCount(2)
        ->and(implode('', $topics[0]))->not->toContain('&#9675;')
        ->and(substr_count($page, '(locked: finish the lessons before its lesson first)'))->toBe(2);

    // Expect no marks of progress once progress is off
    config()->set('aether-lms.features.'.Features::PROGRESS, false);
    $this->actingAs(enrollmentUser('learner'));
    $off = viewsBody($this->get('/lms_courses/course')->assertOk());
    expect($off)->not->toContain('lms-outline__item--completed')->not->toContain('lms-outline__item--locked');
});

it("marks the page as drawn for one user, since the outline's marks are the learner's own", function (): void {
    $this->actingAs(enrollmentUser('learner'));
    request()->attributes->remove(EnrollmentGuard::PER_USER);

    Antlers::parse('{{ lms_outline course="course" }}{{ lessons }}{{ title }}{{ /lessons }}{{ /lms_outline }}', [], trusted: true);

    // Expect the request flagged, so the guard keeps the page out of every cache however the template is built
    expect(request()->attributes->get(EnrollmentGuard::PER_USER))->toBeTrue();
});

it("lists the course's own quizzes on the course page, and a lesson's topics under that lesson only", function (): void {
    // A quiz the course owns
    outlineEntry(Quizzes::COLLECTION, 'final', ['title' => 'Final', 'owner' => 'course', 'pass_percent' => 80, 'questions' => [
        ['id' => 'q1', 'type' => 'choice', 'enabled' => true, 'question' => 'Pick', 'question_fieldtype' => 'radio', 'weighted_score_query' => false, 'options' => [
            ['id' => 'a', 'is_correct' => true, 'label' => 'Right'],
        ]],
    ]]);
    $this->actingAs(enrollmentUser('learner'));

    $page = viewsBody($this->get('/lms_courses/course')->assertOk());

    // Expect the course's quiz, not the lesson's, and the topics under the second lesson alone
    preg_match_all('/<li class="lms-outline__lesson">.*?<\/li>\s*(?=<li class="lms-outline__lesson">|<\/ol>)/s', $page, $lessons);
    expect($page)->toContain('data-quiz="final"')->not->toContain('data-quiz="check"')
        ->and($lessons[0][0])->not->toContain('lms_topics')
        ->and($lessons[0][2])->not->toContain('lms_topics');
});

it('draws a lesson page with the way back, its quiz, and the previous and next lessons', function (): void {
    $this->actingAs(enrollmentUser('learner'));

    $page = viewsBody($this->get('/lms_lessons/two')->assertOk());

    // Expect one level-one heading, a link back to the course, the lesson's quiz, and both neighbors
    expect(substr_count($page, '<h1'))->toBe(1)
        ->and($page)->toContain('<h1>Lesson two</h1>')
        ->and($page)->toContain('<a href="/lms_courses/course">Course &quot;One&quot; &lt;b&gt;</a>')
        ->and($page)->toContain('class="lms-quiz" data-quiz="check"')
        ->and($page)->toContain('<nav class="lms-nav" aria-label="Lesson navigation">')
        ->and($page)->toContain('href="/lms_lessons/one"><span aria-hidden="true">&larr;</span> Previous lesson: Lesson &lt;one&gt;</a>')
        ->and($page)->toContain('href="/lms_lessons/three">Next lesson: Lesson three <span aria-hidden="true">&rarr;</span></a>');
});

it('draws a topic page with the way back to its lesson and the next topic only', function (): void {
    $this->actingAs(enrollmentUser('learner'));

    $page = viewsBody($this->get('/lms_topics/first')->assertOk());

    // Expect the lesson as the way up, the next topic, and no previous one
    expect(substr_count($page, '<h1'))->toBe(1)
        ->and($page)->toContain('<a href="/lms_lessons/two">Lesson two</a>')
        ->and($page)->toContain('aria-label="Topic navigation"')
        ->and($page)->toContain('href="/lms_topics/second">Next topic: Topic second')
        ->and($page)->not->toContain('Previous topic');
});

it('draws the locked page as a document of its own that names the lesson to finish first', function (): void {
    $this->actingAs(enrollmentUser('learner'));

    $response = $this->get('/lms_lessons/three')->assertForbidden()->assertHeader('X-Robots-Tag', 'noindex');
    $page = viewsBody($response);

    // Expect a whole document with the add-on's stylesheet, one heading, and the lesson to finish linked
    expect($page)->toStartWith('<!DOCTYPE html>')
        ->and($page)->toContain('<title>Lesson three: not open yet</title>')
        ->and($page)->toContain('<link rel="stylesheet" href="'.e(Stylesheet::url()).'">')
        ->and($page)->toContain('<main class="lms lms-page lms-locked">')
        ->and(substr_count($page, '<h1'))->toBe(1)
        ->and($page)->toContain('Finish')
        ->and($page)->toContain('<a href="/lms_lessons/two">Lesson two</a>');
});

it('draws the locked page inside the site layout when the site has one', function (): void {
    // Name a layout the site has
    config()->set('aether-lms.views.layout', 'lms-fixture-layout');
    $this->actingAs(enrollmentUser('learner'));

    $page = viewsBody($this->get('/lms_lessons/three')->assertForbidden());

    // Expect the add-on's page template in the layout, not a document of its own
    expect($page)->not->toContain('<!DOCTYPE')
        ->and($page)->toContain('<div class="lms lms-page lms-locked container py-4">')
        ->and(substr_count($page, '<h1'))->toBe(1)
        ->and($page)->toContain('<h1>Lesson three is not open yet</h1>')
        ->and($page)->toContain('<link rel="stylesheet" href="'.e(Stylesheet::url()).'">');
});

it('finds a layout under layouts/ as Statamic does, and hands it the page title', function (): void {
    // Name a layout the site keeps under layouts/ only
    config()->set('aether-lms.views.layout', 'lms-fixture-titled');
    $this->actingAs(enrollmentUser('learner'));

    $page = viewsBody($this->get('/lms_lessons/three')->assertForbidden());

    // Expect the page in that layout, titled
    expect($page)->not->toContain('<!DOCTYPE')
        ->and($page)->toContain('<title>Lesson three: not open yet</title>')
        ->and($page)->toContain('<div class="lms lms-page lms-locked container py-4">');
});

it('draws the not-enrolled page naming the enrollment the user needs', function (): void {
    $this->actingAs(enrollmentUser('stranger'));

    $page = viewsBody($this->get('/lms_lessons/one')->assertForbidden()->assertHeader('X-Robots-Tag', 'noindex'));

    // Expect one heading, the instruction to enroll and the enroll button
    expect(substr_count($page, '<h1'))->toBe(1)
        ->and($page)->toContain('<title>Lesson &lt;one&gt;: enrollment required</title>')
        ->and($page)->toContain('Enroll in the course to view its lessons and topics.')
        ->and($page)->toContain('action="'.route('statamic.aether-lms.enroll', ['course' => 'course']).'"');
});

it('serves the stylesheet, cached for a year at its current version only', function (): void {
    $current = $this->get(Stylesheet::url())->assertOk();
    $stale = $this->get(route(StylesheetController::ROUTE, ['v' => 'old']))->assertOk();

    // Expect the file's contents as CSS, cached long only at the version the link names
    expect($current->getContent())->toBe(Stylesheet::contents())
        ->and($current->headers->get('Content-Type'))->toBe('text/css; charset=utf-8')
        ->and($current->headers->get('Cache-Control'))->toContain('immutable')
        ->and($current->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($stale->headers->get('Cache-Control'))->toContain('max-age=300')->not->toContain('immutable');
});

it('serves the stylesheet with no session, so it sets no cookie and leaves the previous page as it was', function (): void {
    // Visit a lesson, which the session records as the previous page
    $this->actingAs(enrollmentUser('learner'));
    $this->get('/lms_lessons/two')->assertOk();

    $css = $this->get(Stylesheet::url())->assertOk();

    // Expect no cookie on the public response, and the lesson still the previous page
    expect($css->headers->getCookies())->toBe([])
        ->and(session()->previousUrl())->toEndWith('/lms_lessons/two');
});

it('links the stylesheet once a page, and not at all when the site styles the views itself', function (): void {
    // Expect one link from two calls on a page
    expect(substr_count((string) Antlers::parse('{{ lms_styles }}{{ lms_styles }}', [], trusted: true), '<link'))->toBe(1);

    // Expect none once the site turns the stylesheet off
    request()->attributes->remove(LmsStyles::WRITTEN);
    config()->set('aether-lms.views.stylesheet', false);
    expect((string) Antlers::parse('{{ lms_styles }}', [], trusted: true))->toBe('');
});

it('keeps a visible keyboard focus ring on every control, with no later rule taking it away', function (): void {
    // Read the stylesheet's rules in order, without comments
    $css = (string) preg_replace('/\/\*.*?\*\//s', '', Stylesheet::contents());
    preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);
    $selectors = array_map(static fn (array $rule): string => trim($rule[1]), $rules);
    $focus = array_search('.lms :is(a, button, input, select, textarea, summary, [tabindex]):focus-visible', $selectors, true);

    // Expect the ring on links, buttons and every other control, drawn with an outline in the host's focus color
    expect($focus)->toBeInt()
        ->and($rules[(int) $focus][2])->toMatch('/outline:\s*2px solid var\(--uams-focus-ring, #[0-9a-f]{6}\);/')
        ->and($rules[(int) $focus][2])->toContain('outline-offset: 2px');

    // Expect no rule after it, and none anywhere, to set an outline or a box shadow away
    expect(array_slice($rules, (int) $focus + 1))->toBe([]);
    foreach ($rules as $rule) {
        expect($rule[2])->not->toMatch('/outline(-style|-width)?:\s*(none|0)\b/', $rule[1])
            ->and($rule[2])->not->toMatch('/box-shadow:\s*none\b/', $rule[1]);
    }
});

it("offers every view for publishing to where a site's copy replaces the add-on's", function (): void {
    $paths = LaravelServiceProvider::pathsToPublish(ServiceProvider::class, 'aether-lms-views');

    // Expect the add-on's view directory published to the folder Laravel reads first for the namespace
    expect(array_values($paths))->toBe([resource_path('views/vendor/aether-lms')])
        ->and(realpath((string) array_key_first($paths)))->toBe(realpath(__DIR__.'/../../../resources/views'));
});

it('draws no outline while the course structure is off', function (): void {
    config()->set('aether-lms.features.'.Features::STRUCTURE, false);

    expect((string) Antlers::parse('{{ lms_outline course="course" }}x{{ /lms_outline }}{{ lms_outline:nav entry="two" }}y{{ /lms_outline:nav }}', [], trusted: true))->toBe('');
});
