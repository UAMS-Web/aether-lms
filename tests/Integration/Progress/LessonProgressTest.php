<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\Lms\Events\CourseCompleted;
use UAMSWeb\Aether\Lms\Progress\CompleteController;
use UAMSWeb\Aether\Lms\Quizzes\Quizzes;
use UAMSWeb\Aether\Lms\Records\Completion;
use UAMSWeb\Aether\Lms\Records\Enrollment;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;
use UAMSWeb\Aether\Lms\Records\QuizAttempt;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * `POST /!/aether-lms/complete/{entry}` marks a lesson or topic complete, a
 * passing quiz completes the lesson that owns it, linear progression locks a
 * lesson until the ones before it are complete, and `{{ lms_complete }}` and
 * `{{ lms_progress }}` show where a learner stands.
 *
 * @command  vendor/bin/pest tests/Integration/Progress/LessonProgressTest.php
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    // A free course with linear progression and three lessons, the second owning a quiz and a topic
    $this->directory = enrollmentContent();
    $quizzes = mustBe(StatamicCollection::class, Collection::make(Quizzes::COLLECTION), 'quiz collection');
    $quizzes->save();
    outlineEntry(Structure::COURSES, 'course', ['access_mode' => 'free', 'linear_progression' => true, 'lessons' => ['one', 'two', 'three']]);
    outlineEntry(Structure::LESSONS, 'one', ['course' => 'course']);
    outlineEntry(Structure::LESSONS, 'two', ['course' => 'course']);
    outlineEntry(Structure::LESSONS, 'three', ['course' => 'course']);
    outlineEntry(Structure::TOPICS, 'two-topic', ['lesson' => 'two']);
    progressQuiz('quiz', 'two');

    Event::fake([CourseCompleted::class]);
});

afterEach(function (): void {
    (new Filesystem)->deleteDirectory(mustBeString($this->directory, 'the content directory'));
});

/**
 * Save a one-question quiz that passes at 80% on an owner.
 *
 * @param  string  $id  The quiz id.
 * @param  string  $owner  The owning entry's id.
 */
function progressQuiz(string $id, string $owner): void
{
    outlineEntry(Quizzes::COLLECTION, $id, ['title' => 'Check', 'owner' => $owner, 'pass_percent' => 80, 'questions' => [
        ['id' => 'q1', 'type' => 'choice', 'enabled' => true, 'question' => 'Pick', 'question_fieldtype' => 'radio', 'weighted_score_query' => false, 'options' => [
            ['id' => 'a', 'is_correct' => true, 'label' => 'Right'],
            ['id' => 'b', 'is_correct' => false, 'label' => 'Wrong'],
        ]],
    ]]);
}

/**
 * Sign in as a learner enrolled in the course.
 *
 * @param  string  $id  The user id.
 */
function progressLearner(string $id = 'learner'): void
{
    app(LearnerRecords::class)->enroll($id, 'course');
    test()->actingAs(enrollmentUser($id));
}

/**
 * The entry ids a user has completed.
 *
 * @param  string  $userId  The user id.
 * @return list<string> The ids, sorted.
 */
function completedBy(string $userId = 'learner'): array
{
    $ids = Completion::query()->where('user_id', $userId)->pluck('entry_id')->map(fn (mixed $id): string => is_string($id) ? $id : '')->sort()->values()->all();

    return array_values($ids);
}

/**
 * Render a template, trusted as a site's own template is.
 *
 * @param  string  $template  The Antlers template.
 * @return string The output.
 */
function renderProgressTags(string $template): string
{
    return (string) Antlers::parse($template, [], trusted: true);
}

it('marks a lesson without a quiz complete, and the progress tag counts it', function (): void {
    // Mark the first lesson complete from its page
    progressLearner();
    $response = $this->from('/lms_lessons/one')->post('/!/aether-lms/complete/one');

    // Expect a return to the lesson, the completion, and a third of the course done
    $response->assertRedirect('/lms_lessons/one');
    expect(completedBy())->toBe(['one'])
        ->and(renderProgressTags('{{ lms_progress course="course" }}'))->toBe('33')
        ->and(renderProgressTags('{{ lms_progress course="course" }}{{ completed }} of {{ total }}, {{ percent }}%{{ /lms_progress }}'))->toBe('1 of 3, 33.33%')
        ->and(renderProgressTags('{{ lms_complete entry="one" }}'))->toContain('You have completed this lesson.');
});

it('keeps a lesson with a quiz incomplete after a failing attempt, and completes it after a passing one', function (): void {
    // Open the second lesson, then try to complete it by hand
    progressLearner();
    $this->post('/!/aether-lms/complete/one');
    $byHand = $this->from('/lms_lessons/two')->post('/!/aether-lms/complete/two');

    // Expect the refusal, and the tag to say a pass completes it
    $byHand->assertRedirect('/lms_lessons/two')->assertSessionHas(CompleteController::refusalKey('two'), CompleteController::HAS_QUIZ);
    expect(completedBy())->toBe(['one'])
        ->and(renderProgressTags('{{ lms_complete entry="two" }}'))->toContain('Pass the quiz to complete this lesson.');

    // Fail the quiz, then pass it
    $this->from('/lms_lessons/two')->post('/!/aether-lms/quiz/quiz', ['q1' => 'Wrong']);
    $afterFail = completedBy();
    $this->from('/lms_lessons/two')->post('/!/aether-lms/quiz/quiz', ['q1' => 'Right']);

    // Expect the lesson complete only after the pass
    expect($afterFail)->toBe(['one'])
        ->and(completedBy())->toBe(['one', 'two']);
});

it('completes a lesson with two quizzes only once both are passed', function (): void {
    // Add a second quiz to the second lesson, and pass the first
    progressQuiz('second', 'two');
    progressLearner();
    $this->post('/!/aether-lms/complete/one');
    $this->post('/!/aether-lms/quiz/quiz', ['q1' => 'Right']);
    $afterOne = completedBy();

    // Pass the second
    $this->post('/!/aether-lms/quiz/second', ['q1' => 'Right']);

    // Expect the lesson complete only after both
    expect($afterOne)->toBe(['one'])
        ->and(completedBy())->toBe(['one', 'two']);
});

it('shows the locked view for a later lesson, or its topic, until the lessons before it are complete', function (): void {
    // Ask for the third lesson and the second lesson's topic before finishing anything
    progressLearner();
    $lesson = $this->get('/lms_lessons/three');
    $topic = $this->get('/lms_topics/two-topic');

    // Expect each locked, naming the first lesson, and kept out of every cache
    $lesson->assertForbidden()->assertSee('three is not open yet')->assertSee('<a href="/lms_lessons/one">one</a>', false)
        ->assertHeader('X-Statamic-Uncacheable', 'true');
    $topic->assertForbidden()->assertSee('<a href="/lms_lessons/one">one</a>', false);
    $this->get('/lms_lessons/one')->assertOk()->assertSee('Lesson content: one');

    // Finish the first lesson, and expect the third to name the second instead
    $this->post('/!/aether-lms/complete/one');
    $this->get('/lms_topics/two-topic')->assertOk();
    $this->get('/lms_lessons/three')->assertForbidden()->assertSee('<a href="/lms_lessons/two">two</a>', false);
});

it('refuses to complete a locked lesson or take its quiz, recording nothing', function (): void {
    // Try to complete the third lesson, then take the second lesson's quiz, before finishing the first; a flash lasts one request, so check each refusal as it comes
    progressLearner();
    $complete = $this->from('/lms_lessons/three')->post('/!/aether-lms/complete/three');
    $complete->assertSessionHas(CompleteController::refusalKey('three'), CompleteController::LOCKED);
    $quiz = $this->from('/lms_lessons/two')->post('/!/aether-lms/quiz/quiz', ['q1' => 'Right']);

    // Expect both refused, and nothing recorded
    $quiz->assertSessionHas('aether-lms.quiz-result.quiz', ['status' => 'refused', 'refusal' => 'locked']);
    expect(completedBy())->toBe([])
        ->and(QuizAttempt::query()->count())->toBe(0)
        ->and(renderProgressTags('{{ lms_complete entry="three" }}'))->toContain('Finish <a href="/lms_lessons/one">one</a> first.');
});

it('locks nothing for staff, or in a course without linear progression', function (bool $linear, bool $staff): void {
    // Set the course's progression, and sign in
    $course = mustBe(Entry::class, Statamic\Facades\Entry::find('course'), 'course');
    $course->set('linear_progression', $linear);
    $course->save();
    if ($staff) {
        $this->actingAs(enrollmentUser('staff', super: true));
    } else {
        progressLearner();
    }

    // Expect the last lesson open
    $this->get('/lms_lessons/three')->assertOk()->assertSee('Lesson content: three');
})->with([
    'staff in a linear course' => [true, true],
    'a learner in a course without it' => [false, false],
]);

it('locks a later lesson of an open course to a visitor, and opens the first', function (): void {
    // Make the course open, and ask as a visitor
    $course = mustBe(Entry::class, Statamic\Facades\Entry::find('course'), 'course');
    $course->set('access_mode', 'open');
    $course->save();

    // Expect the first lesson open and private, and the second locked with a sign-in link
    $this->get('/lms_lessons/one')->assertOk()->assertHeader('X-Statamic-Uncacheable', 'true');
    $this->get('/lms_lessons/two')->assertForbidden()->assertSee('Sign in</a> to pick up where you left off.', false);
});

it('completes the enrollment and announces it once when the final lesson is completed', function (): void {
    // Complete the first lesson, pass the second's quiz, and complete the third twice
    progressLearner();
    $this->post('/!/aether-lms/complete/one');
    $this->post('/!/aether-lms/quiz/quiz', ['q1' => 'Right']);
    $before = Enrollment::query()->sole()->completed_at;
    $this->post('/!/aether-lms/complete/three');
    $this->post('/!/aether-lms/complete/three');

    // Expect the enrollment completed only by the last lesson, and one announcement
    expect($before)->toBeNull()
        ->and(Enrollment::query()->sole()->completed_at)->not->toBeNull()
        ->and(renderProgressTags('{{ lms_progress course="course" }}'))->toBe('100');
    Event::assertDispatchedTimes(CourseCompleted::class, 1);
});

it('completes a topic without counting it towards the course', function (): void {
    // Open the second lesson and complete its topic
    progressLearner();
    $this->post('/!/aether-lms/complete/one');
    $this->post('/!/aether-lms/complete/two-topic');

    // Expect the topic recorded, and the course still a third done
    expect(completedBy())->toBe(['one', 'two-topic'])
        ->and(renderProgressTags('{{ lms_progress course="course" }}'))->toBe('33');
});

it('sends a visitor to sign in and refuses a user who is not enrolled', function (): void {
    // Submit as a visitor, then as a signed-in user who is not enrolled
    $visitor = $this->from('/lms_lessons/one')->post('/!/aether-lms/complete/one');
    $this->actingAs(enrollmentUser('stranger'));
    $stranger = $this->post('/!/aether-lms/complete/one');

    // Expect the sign-in redirect, the explanation page, and nothing recorded
    $visitor->assertRedirect('/login?redirect=%2Flms_lessons%2Fone');
    $stranger->assertForbidden()->assertSee('Enroll in the course');
    expect(Completion::query()->count())->toBe(0)
        ->and(renderProgressTags('{{ lms_complete entry="one" }}'))->toContain('Enroll in the course to track your progress.');
});

it('answers 404 when progress is off or the id names no live lesson or topic', function (string $case): void {
    // Set the case up
    $entry = match ($case) {
        'progress off' => config()->set('aether-lms.features.progress', false) ?? 'one',
        'a course' => 'course',
        'unknown' => 'nothing',
        'a draft lesson' => outlineEntry(Structure::LESSONS, 'draft', ['course' => 'course'], published: false)->id(),
        default => throw new LogicException("No case {$case}"),
    };
    progressLearner();

    // Expect not found, and the tags silent
    $this->post("/!/aether-lms/complete/{$entry}")->assertNotFound();
    expect(renderProgressTags('{{ lms_complete entry="'.$entry.'" }}'))->toBe('');
})->with(['progress off', 'a course', 'unknown', 'a draft lesson']);

it('renders the form for a lesson the user may complete, and nothing for a course the progress tag cannot find', function (): void {
    // Render the tags as an enrolled learner
    progressLearner();
    $form = renderProgressTags('{{ lms_complete entry="one" }}');

    // Expect the form posting to the route, and the progress tag silent for a lesson-less id
    expect($form)->toContain('action="http://localhost/!/aether-lms/complete/one"')
        ->and($form)->toContain('Mark this lesson complete')
        ->and(renderProgressTags('{{ lms_progress course="nothing" }}'))->toBe('')
        ->and(renderProgressTags('{{ lms_progress course="two-topic" }}'))->toBe('0');
});

it('still locks a later lesson with enrollment off, and leaves a lesson of no course alone', function (): void {
    // Turn enrollment off, and save a lesson that names no course
    config()->set('aether-lms.features.enrollment', false);
    outlineEntry(Structure::LESSONS, 'stray', ['course' => 'nothing']);
    $this->actingAs(enrollmentUser('learner'));

    // Expect the third lesson locked, and the stray lesson served
    $this->get('/lms_lessons/three')->assertForbidden()->assertSee('<a href="/lms_lessons/one">one</a>', false);
    $this->get('/lms_lessons/stray')->assertOk()->assertHeaderMissing('X-Statamic-Uncacheable');
});

it('serves a course page in a linear course without marking it private, when the course is open', function (): void {
    // Make the course open
    $course = mustBe(Entry::class, Statamic\Facades\Entry::find('course'), 'course');
    $course->set('access_mode', 'open');
    $course->save();

    // Expect the course page cacheable as before
    $this->get('/lms_courses/course')->assertOk()->assertHeaderMissing('X-Statamic-Uncacheable');
});
