<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Contracts\Entries\EntryRepository as EntryRepositoryContract;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry;
use Statamic\Entries\EntryCollection;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as Entries;
use Statamic\Stache\Repositories\EntryRepository;
use UAMSWeb\Aether\Lms\Quizzes\Quizzes;
use UAMSWeb\Aether\Lms\Records\Completion;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * What the progress tags cost on a page that carries one for each lesson of a
 * course, and that the memo behind them forgets what a request changes.
 *
 * @command  vendor/bin/pest tests/Integration/Progress/ProgressMemoTest.php
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    // A free linear course of twenty lessons, each owning a quiz, and a learner who completed the first ten
    $this->directory = enrollmentContent();
    mustBe(StatamicCollection::class, Collection::make(Quizzes::COLLECTION), 'quiz collection')->save();
    outlineEntry(Structure::COURSES, 'course', ['access_mode' => 'free', 'linear_progression' => true, 'lessons' => memoLessons()]);
    foreach (memoLessons() as $id) {
        outlineEntry(Structure::LESSONS, $id, ['course' => 'course']);
        outlineEntry(Quizzes::COLLECTION, "q-{$id}", ['title' => 'Check', 'owner' => $id, 'pass_percent' => 80, 'questions' => []]);
    }
    app(LearnerRecords::class)->enroll('learner', 'course');
    foreach (array_slice(memoLessons(), 0, 10) as $id) {
        app(LearnerRecords::class)->completeLesson('learner', $id);
    }
    $this->actingAs(enrollmentUser('learner'));
});

afterEach(function (): void {
    (new Filesystem)->deleteDirectory(mustBeString($this->directory, 'the content directory'));
});

/**
 * The course's lesson ids, in order.
 *
 * @return list<string> Twenty ids.
 */
function memoLessons(): array
{
    return array_map(fn (int $i): string => "l{$i}", range(1, 20));
}

/**
 * Render a template on a request of its own.
 *
 * @param  string  $template  The Antlers template.
 * @return string The output.
 */
function memoRender(string $template): string
{
    app()->instance('request', Request::create('/page'));

    return (string) Antlers::parse($template, [], trusted: true);
}

it('scans the quizzes once and reads completions once for a page with a completion tag per lesson', function (): void {
    // Count quiz scans and completion queries over a page of twenty completion tags and a progress tag
    $repository = new class(app('stache')) extends EntryRepository
    {
        public int $scans = 0;

        public int $lookups = 0;

        public function find(mixed $id): ?EntryContract
        {
            $this->lookups++;

            return parent::find($id);
        }

        public function whereCollection(string $handle): EntryCollection
        {
            $this->scans++;

            return parent::whereCollection($handle);
        }
    };
    app()->instance(EntryRepositoryContract::class, $repository);
    Entries::clearResolvedInstance(EntryRepositoryContract::class);
    $completionReads = 0;
    DB::listen(function (QueryExecuted $query) use (&$completionReads): void {
        $completionReads += str_contains($query->sql, (new Completion)->getTable()) ? 1 : 0;
    });
    $template = implode('', array_map(fn (string $id): string => "{{ lms_complete entry=\"{$id}\" }}{{ /lms_complete }}", memoLessons())).'{{ lms_progress course="course" }}';

    // Expect the counts the memo allows, against 1,321 lookups, 20 scans and 197 queries without it, and the learner shown halfway
    expect(memoRender($template))->toEndWith('50')
        ->and($repository->scans)->toBe(1)
        ->and($repository->lookups)->toBeLessThan(200)
        ->and($completionReads)->toBe(1);
});

it('counts a lesson completed during the request', function (): void {
    // Read progress, complete a lesson in the same request, and read it again
    expect(memoRender('{{ lms_progress course="course" }}'))->toBe('50');
    app(LearnerRecords::class)->completeLesson('learner', 'l11');

    expect((string) Antlers::parse('{{ lms_progress course="course" }}', [], trusted: true))->toBe('55');
});

it('reads the course again after an entry is saved or deleted during the request', function (string $change): void {
    // Read progress, change the course's content in the same request, and read it again
    expect(memoRender('{{ lms_progress course="course" }}'))->toBe('50');
    match ($change) {
        'saved' => outlineEntry(Structure::COURSES, 'course', ['access_mode' => 'free', 'linear_progression' => true, 'lessons' => array_slice(memoLessons(), 0, 10)]),
        default => mustBe(Entry::class, Entries::find('l20'), 'lesson')->delete(),
    };

    expect((string) Antlers::parse('{{ lms_progress course="course" }}', [], trusted: true))->toBe($change === 'saved' ? '100' : '52');
})->with(['saved', 'deleted']);

it('reads the quizzes again after a quiz is saved during the request', function (): void {
    // A lesson whose quiz is taken away shows the button to complete it by hand
    $template = '{{ lms_complete entry="l11" }}{{ if has_quiz }}quiz{{ else }}by hand{{ /if }}{{ /lms_complete }}';
    expect(memoRender($template))->toBe('quiz');
    outlineEntry(Quizzes::COLLECTION, 'q-l11', ['title' => 'Check', 'owner' => 'l11', 'pass_percent' => 80, 'questions' => []], published: false);

    expect((string) Antlers::parse($template, [], trusted: true))->toBe('by hand');
});

it('starts again on a new request', function (): void {
    // Read progress, write a completion behind the memo's back, and read it on a new request
    expect(memoRender('{{ lms_progress course="course" }}'))->toBe('50');
    Completion::query()->insert(['user_id' => 'learner', 'entry_id' => 'l11', 'completed_at' => now()]);

    expect((string) Antlers::parse('{{ lms_progress course="course" }}', [], trusted: true))->toBe('50')
        ->and(memoRender('{{ lms_progress course="course" }}'))->toBe('55');
});
