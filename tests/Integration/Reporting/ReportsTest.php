<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Statamic\Auth\File\User;
use Statamic\Auth\Permission as RegisteredPermission;
use Statamic\Auth\PermissionCache;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Facades\Permission;
use UAMSWeb\Aether\Lms\Quizzes\Quizzes;
use UAMSWeb\Aether\Lms\Records\Completion;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;
use UAMSWeb\Aether\Lms\Records\QuizAttempt;
use UAMSWeb\Aether\Lms\Reporting\Reports;
use UAMSWeb\Aether\Lms\Reporting\ReportsController;

/**
 * The Control Panel's LMS reports: the course report, its CSV export, and the
 * review of quiz attempts pending a person's mark, each behind the
 * `view lms reports` permission.
 *
 * @command  vendor/bin/pest tests/Integration/Reporting/ReportsTest.php
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Two courses, each with a lesson, and a quiz on the first course's lesson with a free-text question
    $this->directory = enrollmentContent();
    enrollmentCourse('first', 'free');
    enrollmentCourse('second', 'free');
    mustBe(StatamicCollection::class, Collection::make(Quizzes::COLLECTION), 'quiz collection')->save();
    outlineEntry(Quizzes::COLLECTION, 'essay', ['title' => 'Essay', 'owner' => 'first-lesson', 'pass_percent' => 70, 'questions' => [
        ['id' => 'q1', 'type' => 'free_text', 'enabled' => true, 'question' => 'Explain'],
    ]]);
});

afterEach(function (): void {
    // Remove the test's content
    Date::setTestNow();
    (new Filesystem)->deleteDirectory(mustBeString($this->directory, 'the content directory'));
});

/**
 * A Control Panel user holding the given permissions, kept in Statamic's permission cache rather than a roles file.
 *
 * @param  string  $id  The user id.
 * @param  list<string>  $permissions  The permissions.
 * @return User The user.
 */
function reportsUser(string $id, array $permissions): User
{
    $user = new User;
    $user->id($id);
    $user->email("{$id}@example.test");

    app(PermissionCache::class)->put($id, collect($permissions));

    return $user;
}

/**
 * A Control Panel address.
 *
 * @param  string  $route  The route name.
 * @param  array<string, mixed>  $parameters  The parameters.
 * @return string The address.
 */
function reportsUrl(string $route, array $parameters = []): string
{
    return mustBeString(cp_route($route, $parameters), "the {$route} address");
}

it('refuses every page and action to a Control Panel user without the permission, and serves a user with it', function (): void {
    // An attempt to mark, and a user who may open the Control Panel but not the reports
    $attempt = app(LearnerRecords::class)->recordAttempt('learner', 'essay', 0, 0, false, true, ['q1' => 'An answer']);
    $this->actingAs(reportsUser('plain', ['access cp']));

    // Expect every page and the mark refused
    $this->get(reportsUrl(ReportsController::INDEX, ['course' => 'first']))->assertForbidden();
    $this->get(reportsUrl(ReportsController::EXPORT, ['course' => 'first']))->assertForbidden();
    $this->get(reportsUrl(ReportsController::REVIEWS))->assertForbidden();
    $this->post(reportsUrl(ReportsController::MARK, ['attempt' => $attempt->id]), ['percentage' => 90])->assertForbidden();
    expect($attempt->refresh()->pending_review)->toBeTrue();

    // Expect a user with the permission served
    $this->actingAs(reportsUser('reporter', ['access cp', Reports::PERMISSION]));
    $this->get(reportsUrl(ReportsController::INDEX, ['course' => 'first']))->assertOk()->assertSee('LMS reports');
    $this->get(reportsUrl(ReportsController::REVIEWS))->assertOk()->assertSee('essay: learner');
});

it('registers the reports permission, labelled, for roles to grant', function (): void {
    // Run the permission extensions, as the Control Panel does before reading them
    Permission::boot();
    $permission = mustBe(RegisteredPermission::class, Permission::get(Reports::PERMISSION), 'the reports permission');

    // Expect it registered, with its label
    expect($permission->label())->toBe('View LMS reports');
});

it('answers 404 while the reporting switch is off', function (): void {
    config()->set('aether-lms.features.reporting', false);
    $this->actingAs(reportsUser('reporter', ['access cp', Reports::PERMISSION]));

    $this->get(reportsUrl(ReportsController::INDEX))->assertNotFound();
});

it("lists the chosen course's learners with their enrollment, progress, best quiz score and completion", function (): void {
    // One learner who finished the first course with a marked quiz, one who has started it, and one in the second course only
    $records = app(LearnerRecords::class);
    Date::setTestNow('2026-12-01 09:00:00');
    $records->enroll('learner-done', 'first');
    $records->enroll('learner-started', 'first');
    $records->enroll('learner-elsewhere', 'second');
    Date::setTestNow('2026-12-10 09:00:00');
    $records->recordAttempt('learner-done', 'essay', 0, 85, true, false);
    $records->recordAttempt('learner-done', 'essay', 0, 60, false, false);
    $records->recordAttempt('learner-started', 'essay', 0, 99, false, true);
    $records->completeLesson('learner-done', 'first-lesson');
    $records->completeCourse('learner-done', 'first');
    Date::setTestNow();

    // Expect the two learners of the first course, and a pending attempt's score left out of the best
    $rows = iterator_to_array(app(Reports::class)->rows(mustBe(Entry::class, app(Reports::class)->course('first'), 'course')), false);
    expect($rows)->toBe([
        ['learner' => 'learner-done', 'email' => '', 'enrolled_at' => '2026-12-01', 'progress' => 100.0, 'best_quiz' => 85.0, 'completed_at' => '2026-12-10'],
        ['learner' => 'learner-started', 'email' => '', 'enrolled_at' => '2026-12-01', 'progress' => 0.0, 'best_quiz' => null, 'completed_at' => null],
    ]);

    // Expect the page to show the first course's learners and not the second's
    $this->actingAs(reportsUser('reporter', ['access cp', Reports::PERMISSION]));
    $this->get(reportsUrl(ReportsController::INDEX, ['course' => 'first']))->assertOk()
        ->assertSee('2 learners')->assertSee('learner-done')->assertSee('learner-started')->assertDontSee('learner-elsewhere');
});

it('exports the report as CSV with only its columns, and a formula-like value made text', function (): void {
    // A learner whose id a spreadsheet would read as a formula
    app(LearnerRecords::class)->enroll('=HYPERLINK("http://example.test")', 'first');
    $this->actingAs(reportsUser('reporter', ['access cp', Reports::PERMISSION]));

    // Download the export
    $response = $this->get(reportsUrl(ReportsController::EXPORT, ['course' => 'first']));
    $lines = array_map(fn (string $line): array => str_getcsv($line, ',', '"', ''), explode("\n", trim($response->streamedContent())));

    // Expect the header, one row of six cells, and the value led by an apostrophe
    $response->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    expect($lines[0])->toBe(Reports::COLUMNS)
        ->and($lines)->toHaveCount(2)
        ->and($lines[1])->toHaveCount(6)
        ->and($lines[1][0])->toBe('\'=HYPERLINK("http://example.test")')
        ->and(strtolower($response->streamedContent()))->not->toContain('password')->not->toContain('token');
});

it('makes every formula-like start text, and leaves other values alone', function (mixed $value, string $expected): void {
    expect(Reports::cell($value))->toBe($expected);
})->with([
    'equals' => ['=1+1', "'=1+1"],
    'plus' => ['+1', "'+1"],
    'minus' => ['-1', "'-1"],
    'at' => ['@SUM(A1)', "'@SUM(A1)"],
    'tab' => ["\t=1", "'\t=1"],
    'plain text' => ['Learner', 'Learner'],
    'a whole percentage' => [100.0, '100'],
    'a fraction' => [33.33, '33.33'],
    'null' => [null, ''],
]);

it('exports a course of 5,000 learners a chunk at a time, within the default memory limit', function (): void {
    // Enroll 5,000 learners directly
    $now = Date::now()->toDateTimeString();
    foreach (array_chunk(range(1, 5000), 1000) as $chunk) {
        DB::table('lms_enrollments')->insert(array_map(fn (int $n): array => ['user_id' => "learner-{$n}", 'course_id' => 'first', 'enrolled_at' => $now, 'by_group' => false], $chunk));
    }

    // Write the export to a temporary stream, measuring the memory it takes
    $stream = fopen('php://temp', 'w+');
    if ($stream === false) {
        throw new RuntimeException('Could not open a temporary stream.');
    }
    $course = mustBe(Entry::class, app(Reports::class)->course('first'), 'course');
    gc_collect_cycles();
    memory_reset_peak_usage();
    $before = memory_get_usage();
    app(Reports::class)->writeCsv($course, $stream);
    $used = memory_get_peak_usage() - $before;
    rewind($stream);
    $lines = substr_count((string) stream_get_contents($stream), "\n");

    // Expect every learner written, using far less than PHP's default 128M
    expect($lines)->toBe(5001)
        ->and($used)->toBeLessThan(32 * 1024 * 1024);
});

it('records a mark on a pending attempt, finishing it and completing the lesson on a pass', function (float $mark, bool $passed): void {
    // A learner enrolled in the first course with an attempt pending review
    $records = app(LearnerRecords::class);
    $records->enroll('learner', 'first');

    $attempt = $records->recordAttempt('learner', 'essay', 0, 0, false, true, ['q1' => 'An answer']);
    $this->actingAs(reportsUser('reporter', ['access cp', Reports::PERMISSION]));

    // Record the mark
    $this->post(reportsUrl(ReportsController::MARK, ['attempt' => $attempt->id]), ['percentage' => $mark])
        ->assertRedirect(reportsUrl(ReportsController::REVIEWS));

    // Expect the attempt finished with the mark and its reviewer, and the lesson complete only on a pass
    $attempt->refresh();
    expect([$attempt->percentage, $attempt->passed, $attempt->pending_review, $attempt->reviewed_by, $attempt->reviewed_at !== null])
        ->toBe([$mark, $passed, false, 'reporter', true])
        ->and(Completion::query()->where('user_id', 'learner')->where('entry_id', 'first-lesson')->exists())->toBe($passed);
})->with([
    'a pass' => [80.0, true],
    'a mark below the pass threshold' => [40.0, false],
]);

it('refuses a mark out of range, and an attempt that is not pending review', function (): void {
    // One attempt pending and one already scored
    $records = app(LearnerRecords::class);
    $pending = $records->recordAttempt('learner', 'essay', 0, 0, false, true);
    $scored = $records->recordAttempt('learner', 'essay', 0, 50, false, false);
    $this->actingAs(reportsUser('reporter', ['access cp', Reports::PERMISSION]));

    // Expect a mark over 100 rejected, and the scored attempt not found for marking
    $this->post(reportsUrl(ReportsController::MARK, ['attempt' => $pending->id]), ['percentage' => 150])->assertSessionHasErrors('percentage');
    $this->post(reportsUrl(ReportsController::MARK, ['attempt' => $scored->id]), ['percentage' => 90])->assertNotFound();
    expect($pending->refresh()->pending_review)->toBeTrue()
        ->and(QuizAttempt::query()->whereKey($scored->id)->value('percentage'))->toEqual(50);
});

it('refuses to mark an attempt twice through the records', function (): void {
    $records = app(LearnerRecords::class);
    $attempt = $records->recordAttempt('learner', 'essay', 0, 0, false, true);
    $records->markAttempt($attempt, 80, true, 'reporter');

    expect(fn () => $records->markAttempt($attempt, 90, true, 'reporter'))->toThrow(LogicException::class);
});
