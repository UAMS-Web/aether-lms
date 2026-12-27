<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as Entries;
use UAMSWeb\Aether\Lms\Enrollment\EnrollmentGuard;
use UAMSWeb\Aether\Lms\Quizzes\Quizzes;
use UAMSWeb\Aether\Lms\Records\Enrollment;
use UAMSWeb\Aether\Lms\Records\IssuedCertificate;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * `{{ lms_dashboard }}` shows the signed-in learner their courses with progress,
 * their certificates and their recent quiz attempts, and a visitor nothing.
 *
 * @command  vendor/bin/pest tests/Integration/Dashboard/DashboardTagTest.php
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Give the test its content: a course with a template the learner completed, and one with two lessons they are halfway through
    $this->directory = certificateContent();
    enrollmentCourse('done', 'free');
    certificateTemplate('template', 'done');
    outlineEntry(Structure::COURSES, 'doing', ['access_mode' => 'free', 'lessons' => ['doing-one', 'doing-two']]);
    outlineEntry(Structure::LESSONS, 'doing-one', ['course' => 'doing']);
    outlineEntry(Structure::LESSONS, 'doing-two', ['course' => 'doing']);

    // A quiz on the course in progress
    mustBe(StatamicCollection::class, Collection::make(Quizzes::COLLECTION), 'quiz collection')->save();
    outlineEntry(Quizzes::COLLECTION, 'quiz', ['owner' => 'doing-one', 'pass_percent' => 80]);

    // Titles to read back, one needing escaping
    foreach (['done' => 'Done & dusted', 'doing' => 'Doing', 'doing-two' => 'Second lesson', 'quiz' => 'Check-in'] as $id => $title) {
        certificateRetitle($id, $title);
    }

    // The learner's records: one course completed on a known date, the other started
    $this->learner = certificateLearner('learner', 'Learner');
    $records = app(LearnerRecords::class);
    Date::setTestNow('2026-12-01 10:00:00');
    $records->enroll('learner', 'done');
    $records->completeLesson('learner', 'done-lesson');
    Date::setTestNow('2026-12-24 15:00:00');
    $records->completeCourse('learner', 'done');
    Date::setTestNow('2026-12-26 09:00:00');
    $records->enroll('learner', 'doing');
    $records->completeLesson('learner', 'doing-one');
    $records->recordAttempt('learner', 'quiz', 1, 100, true, false);
    Date::setTestNow();
    $this->code = IssuedCertificate::query()->sole()->code;
});

afterEach(function (): void {
    // Remove the test's content
    Date::setTestNow();
    (new Filesystem)->deleteDirectory($this->directory);
});

/**
 * Render a template.
 *
 * @param  string  $template  The Antlers template.
 * @return string The output.
 */
function renderDashboard(string $template = '{{ lms_dashboard }}'): string
{
    return (string) Antlers::parse($template, [], trusted: true);
}

/**
 * The pair template that prints each course row on one line.
 */
const DASHBOARD_COURSES = '{{ lms_dashboard }}{{ courses }}{{ course_id }}|{{ course_title }}|{{ course_url }}|{{ percent }}|{{ completed_lessons }}/{{ total_lessons }}|{{ if is_complete }}complete{{ else }}open{{ /if }}|{{ completed_at format="Y-m-d" }}|{{ next_lesson_title }}|{{ next_lesson_url }}|{{ certificate_url }};{{ /courses }}{{ /lms_dashboard }}';

it("lists the learner's two courses, newest first, with progress, the next lesson, and the completion date and certificate", function (): void {
    // Render the courses as the learner
    $this->actingAs($this->learner);

    // Expect the course in progress first, with its next lesson, then the completed one with its date and certificate
    expect(renderDashboard(DASHBOARD_COURSES))->toBe(
        'doing|Doing|/lms_courses/doing|50|1/2|open||Second lesson|/lms_lessons/doing-two|;'
        ."done|Done & dusted|/lms_courses/done|100|1/1|complete|2026-12-24|||http://localhost/!/aether-lms/certificates/{$this->code}/download;"
    )->and(request()->attributes->get(EnrollmentGuard::PER_USER))->toBeTrue();
});

it("lists the learner's certificates and quiz attempts", function (): void {
    // Render the certificates and attempts as the learner
    $this->actingAs($this->learner);
    $template = '{{ lms_dashboard }}{{ certificates }}{{ code }}|{{ course_title }}|{{ completed_at format="Y-m-d" }}|{{ download_url }}|{{ verify_url }};{{ /certificates }}#{{ attempts }}{{ quiz_title }}|{{ quiz_url }}|{{ percentage }}|{{ if passed }}passed{{ /if }}|{{ submitted_at format="Y-m-d" }};{{ /attempts }}{{ /lms_dashboard }}';

    // Expect the certificate as issued and the attempt linked to the lesson it is taken on
    $base = "http://localhost/!/aether-lms/certificates/{$this->code}";
    expect(renderDashboard($template))->toBe("{$this->code}|Done & dusted|2026-12-24|{$base}/download|{$base};#Check-in|/lms_lessons/doing-one|100|passed|2026-12-26;");
});

it("renders the add-on's view with headings, lists, links and escaped titles", function (): void {
    // Render the single tag as the learner
    $this->actingAs($this->learner);
    $html = renderDashboard();

    // Expect each section's heading, the rows as list items, and the links each row needs
    expect($html)->toContain('<h2>My courses</h2>')
        ->toContain('<h2>Certificates</h2>')
        ->toContain('<h2>Recent quiz attempts</h2>')
        ->toContain('<a href="/lms_lessons/doing-two">Continue with Second lesson<span class="sr-only"> in Doing</span></a>')
        ->toContain('<progress class="lms-dashboard__progress" max="100" value="50" aria-label="Progress in Doing">50%</progress>')
        ->toContain('Completed <time datetime="2026-12-24">December 24, 2026</time>')
        ->toContain("<a href=\"http://localhost/!/aether-lms/certificates/{$this->code}/download\">Download your certificate<span class=\"sr-only\"> for Done &amp; dusted</span></a>")
        ->toContain('<a href="/lms_lessons/doing-one">Check-in<span class="sr-only">, on doing-one</span></a>:')
        ->and(substr_count($html, '<li class="lms-dashboard__course'))->toBe(2)
        ->and($html)->not->toContain('<h1');
});

it("shows a learner with no enrollments the empty state, and none of another learner's data", function (): void {
    // Render as another learner, who has no records
    $this->actingAs(certificateLearner('other', 'Other'));
    $html = renderDashboard();

    // Expect the empty states and nothing of the first learner's
    expect($html)->toContain('You are not enrolled in any courses yet.')
        ->toContain('You have not earned a certificate yet.')
        ->toContain('You have not taken a quiz yet.')
        ->not->toContain('Doing')
        ->not->toContain($this->code)
        ->not->toContain('Check-in')
        ->and(renderDashboard('{{ lms_dashboard }}{{ course_count }}{{ /lms_dashboard }}'))->toBe('0');
});

it('renders nothing for a visitor, and marks the page per user', function (): void {
    // Render signed out
    expect(renderDashboard())->toBe('')
        ->and(renderDashboard('{{ lms_dashboard }}x{{ /lms_dashboard }}'))->toBe('')
        ->and(request()->attributes->get(EnrollmentGuard::PER_USER))->toBeTrue();
});

it('renders nothing while the dashboard or the course structure is off, leaving the page cacheable', function (string $feature): void {
    // Switch the feature off and render as the learner
    config()->set("aether-lms.features.{$feature}", false);
    $this->actingAs($this->learner);

    // Expect nothing
    expect(renderDashboard())->toBe('')
        ->and(request()->attributes->get(EnrollmentGuard::PER_USER))->toBeNull();
})->with(['dashboard', 'structure']);

it('leaves out the certificates and the quiz attempts while their features are off', function (): void {
    // Switch certificates and quizzes off
    config()->set('aether-lms.features.certificates', false);
    config()->set('aether-lms.features.quizzes', false);
    $this->actingAs($this->learner);
    $html = renderDashboard();

    // Expect the courses without a certificate link, and neither section
    expect($html)->toContain('My courses')
        ->not->toContain('Certificates')
        ->not->toContain('Recent quiz attempts')
        ->not->toContain('/download')
        ->and(renderDashboard('{{ lms_dashboard }}{{ certificates }}x{{ /certificates }}{{ attempts }}y{{ /attempts }}{{ /lms_dashboard }}'))->toBe('');
});

it('completes an enrollment whose lessons are all done, issuing its certificate, as the progress tags do', function (): void {
    // Complete the second lesson without completing the course, and give that course a template
    certificateTemplate('doing-template', 'doing');
    app(LearnerRecords::class)->completeLesson('learner', 'doing-two');
    $this->actingAs($this->learner);

    // Expect the course complete, with a certificate, on the dashboard
    $row = renderDashboard('{{ lms_dashboard }}{{ courses }}{{ if course_id == "doing" }}{{ if is_complete }}complete{{ /if }}|{{ certificate_url }}{{ /if }}{{ /courses }}{{ /lms_dashboard }}');
    $code = IssuedCertificate::query()->where('course_id', 'doing')->sole()->code;
    expect($row)->toBe("complete|http://localhost/!/aether-lms/certificates/{$code}/download")
        ->and(Enrollment::query()->where('course_id', 'doing')->sole()->completed_at)->not->toBeNull();
});

it('issues the certificate a completed course has none of', function (): void {
    // Lose the certificate, as when issuing failed or the template came later
    IssuedCertificate::query()->delete();
    $this->actingAs($this->learner);

    // Expect it issued again and linked
    $output = renderDashboard('{{ lms_dashboard }}{{ certificates }}{{ code }}{{ /certificates }}{{ /lms_dashboard }}');
    expect($output)->toBe(IssuedCertificate::query()->sole()->code);
});

it('leaves out a course that is no longer live, and an attempt at a quiz that is gone', function (): void {
    // Unpublish the course in progress and delete the quiz
    outlineEntry(Structure::COURSES, 'doing', ['access_mode' => 'free', 'lessons' => ['doing-one', 'doing-two']], published: false);
    mustBe(StatamicEntry::class, Entries::find('quiz'), 'the quiz')->delete();
    $this->actingAs($this->learner);

    // Expect only the completed course, and no attempts
    expect(renderDashboard('{{ lms_dashboard }}{{ courses }}{{ course_id }};{{ /courses }}#{{ attempts }}{{ quiz_title }}{{ /attempts }}{{ /lms_dashboard }}'))->toBe('done;#');
});

it('lists the latest attempts up to the limit, newest first', function (int $limit, string $expected): void {
    // Record two more attempts, a day apart, then render with the limit
    $records = app(LearnerRecords::class);
    Date::setTestNow('2026-12-27 09:00:00');
    $records->recordAttempt('learner', 'quiz', 0, 40, false, false);
    Date::setTestNow('2026-12-28 09:00:00');
    $records->recordAttempt('learner', 'quiz', 0, 0, false, true);
    Date::setTestNow();
    $this->actingAs($this->learner);

    // Expect the newest first, cut at the limit
    expect(renderDashboard("{{ lms_dashboard attempts=\"{$limit}\" }}{{ attempts }}{{ percentage }}{{ if pending_review }}r{{ /if }};{{ /attempts }}{{ /lms_dashboard }}"))->toBe($expected);
})->with([
    'two' => [2, '0r;40;'],
    'all' => [5, '0r;40;100;'],
    'none' => [0, ''],
]);

it('escapes every title it prints, as text and in an attribute', function (): void {
    // Give each entry a title carrying markup and quotes, and issue the certificate again under the new course title
    foreach (['done' => 'D', 'doing' => 'C', 'doing-one' => 'P', 'doing-two' => 'L', 'quiz' => 'Q'] as $id => $mark) {
        certificateRetitle($id, "<b>\"{$mark}\"</b>");
    }
    IssuedCertificate::query()->delete();
    $this->actingAs($this->learner);
    $html = renderDashboard();

    // Expect each title escaped wherever it is printed, and no raw markup
    $counts = array_map(fn (string $mark): int => substr_count($html, "&lt;b&gt;&quot;{$mark}&quot;&lt;/b&gt;"), ['D' => 'D', 'C' => 'C', 'P' => 'P', 'L' => 'L', 'Q' => 'Q']);
    expect($counts)->toBe(['D' => 5, 'C' => 3, 'P' => 1, 'L' => 1, 'Q' => 1])
        ->and($html)->not->toContain('<b>');
});

it('leaves out a course in progress the learner may no longer open, as when they left the group that enrolled them', function (bool $member, string $expected): void {
    // Enroll the learner in a closed course through a group, before the course in progress, then keep them in it or not
    enrollmentGroups($this->directory, 'cohort');
    enrollmentCourse('grouped', 'closed');
    outlineEntry(Structure::COURSES, 'grouped', ['access_mode' => 'closed', 'groups' => ['cohort'], 'lessons' => ['grouped-lesson']]);
    Date::setTestNow('2026-12-25 09:00:00');
    app(LearnerRecords::class)->enrollThroughGroup('learner', 'grouped');
    Date::setTestNow();
    if ($member) {
        $this->learner->groups(['cohort']);
        $this->learner->save();
    }
    $this->actingAs($this->learner);

    // Expect the course listed only while the learner may open it
    expect(renderDashboard('{{ lms_dashboard }}{{ courses }}{{ course_id }};{{ /courses }}{{ /lms_dashboard }}'))->toBe($expected);
})->with([
    'still a member' => [true, 'doing;grouped;done;'],
    'no longer a member' => [false, 'doing;done;'],
]);

it('leaves the quiz section out when it lists no attempts', function (): void {
    // Render with a limit of 0
    $this->actingAs($this->learner);

    // Expect no quiz section
    expect(renderDashboard('{{ lms_dashboard attempts="0" }}{{ if quizzes_enabled }}quizzes{{ /if }}{{ /lms_dashboard }}'))->toBe('');
});

it('links a course, lesson or quiz page only to a web address, escaped', function (string $redirect, ?string $href): void {
    // Give the course in progress, its next lesson and the quiz's lesson a redirect, as a host's blueprint field could
    foreach (['doing', 'doing-two', 'doing-one'] as $id) {
        $entry = mustBe(StatamicEntry::class, Entries::find($id), $id);
        $entry->set('redirect', $redirect);
        $entry->save();
    }

    $this->actingAs($this->learner);
    $html = renderDashboard();

    // Expect each link escaped, or the titles shown without one
    if ($href === null) {
        expect($html)->not->toContain('javascript')
            ->and($html)->toContain('<h3 class="lms-dashboard__course-title">Doing</h3>')
            ->and($html)->not->toContain('lms-dashboard__next');
    } else {
        expect(substr_count($html, 'href="'.$href.'"'))->toBe(3)
            ->and($html)->not->toContain('<b>');
    }
})->with([
    'a refused scheme' => ['javascript:alert(1)', null],
    'an address to escape' => ['/a"><b>x', '/a&quot;&gt;&lt;b&gt;x'],
]);
