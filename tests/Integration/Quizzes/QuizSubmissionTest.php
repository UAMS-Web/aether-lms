<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\Lms\Events\QuizPassed;
use UAMSWeb\Aether\Lms\Quizzes\QuizController;
use UAMSWeb\Aether\Lms\Quizzes\Quizzes;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;
use UAMSWeb\Aether\Lms\Records\QuizAttempt;

/**
 * `POST /!/aether-lms/quiz/{quiz}` scores a learner's answers and records the
 * attempt, and `{{ lms_quiz }}` renders the quiz, the result, or why the
 * learner cannot submit it.
 *
 * @command  vendor/bin/pest tests/Integration/Quizzes/QuizSubmissionTest.php
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Give the test its content: a free and an open course, each with a lesson, and the quiz collection
    $this->directory = enrollmentContent();
    enrollmentCourse('free', 'free');
    enrollmentCourse('open', 'open');
    $quizzes = mustBe(StatamicCollection::class, Collection::make(Quizzes::COLLECTION), 'quiz collection');
    $quizzes->save();

    // A quiz on the free course's lesson, with one choice question and two attempts
    outlineEntry(Quizzes::COLLECTION, 'quiz', ['title' => 'Check-in', 'owner' => 'free-lesson', 'pass_percent' => 80, 'attempt_limit' => 2, 'questions' => [
        ['id' => 'q1', 'type' => 'choice', 'enabled' => true, 'question' => 'Pick the right one', 'question_fieldtype' => 'radio', 'weighted_score_query' => false, 'answer_explanation' => 'Right is right.', 'options' => [
            ['id' => 'a', 'is_correct' => true, 'label' => 'Right'],
            ['id' => 'b', 'is_correct' => false, 'label' => 'Wrong'],
        ]],
    ]]);

    // A quiz on the open course itself, with a free-text question as well
    outlineEntry(Quizzes::COLLECTION, 'written', ['title' => 'Written', 'owner' => 'open', 'pass_percent' => 50, 'questions' => [
        ['id' => 'q1', 'type' => 'choice', 'enabled' => true, 'question' => 'Pick the right one', 'question_fieldtype' => 'radio', 'weighted_score_query' => false, 'options' => [
            ['id' => 'a', 'is_correct' => true, 'label' => 'Right'],
            ['id' => 'b', 'is_correct' => false, 'label' => 'Wrong'],
        ]],
        ['id' => 'q2', 'type' => 'free_text', 'enabled' => true, 'question' => 'Explain why'],
    ]]);

    Event::fake([QuizPassed::class]);
});

afterEach(function (): void {
    (new Filesystem)->deleteDirectory(mustBeString($this->directory, 'the content directory'));
});

/**
 * Enroll a user in the free course.
 *
 * @param  string  $userId  The user id.
 */
function enrollInFreeCourse(string $userId): void
{
    app(LearnerRecords::class)->enroll($userId, 'free');
}

/**
 * Render the quiz tag, trusted as a site's own template is.
 *
 * @param  string  $quiz  The quiz id.
 * @return string The output.
 */
function renderQuizTag(string $quiz): string
{
    return (string) Antlers::parse('{{ lms_quiz quiz="'.$quiz.'" }}', [], trusted: true);
}

it('records a passing attempt with its score, percentage and answers, and shows the result', function (): void {
    // Submit the right answer as an enrolled learner, from the lesson page
    enrollInFreeCourse('learner');
    $this->actingAs(enrollmentUser('learner'));
    $response = $this->from('/lms_lessons/free-lesson')->post('/!/aether-lms/quiz/quiz', ['q1' => 'Right', 'unrelated' => 'x']);

    // Expect one passed attempt, the pass announced, and a return to the lesson with the result
    $response->assertRedirect('/lms_lessons/free-lesson');

    $attempt = mustBe(QuizAttempt::class, QuizAttempt::query()->sole(), 'attempt');
    expect([$attempt->user_id, $attempt->quiz_id, $attempt->score, $attempt->percentage, $attempt->passed, $attempt->pending_review, $attempt->answers])
        ->toBe(['learner', 'quiz', 1.0, 100.0, true, false, ['q1' => 'Right']]);
    Event::assertDispatchedTimes(QuizPassed::class, 1);
    $response->assertSessionHas(QuizController::resultKey('quiz'), fn (array $result): bool => $result['status'] === 'passed' && $result['percent'] === 100.0);

    // Expect the tag to show the pass, the explanation and the attempts left
    session()->flash(QuizController::resultKey('quiz'), session(QuizController::resultKey('quiz')));
    $html = renderQuizTag('quiz');
    expect($html)->toContain('You passed with 100%')
        ->and($html)->toContain('Right is right.')
        ->and($html)->toContain('You have used 1 of 2 attempts; 1 remains.');
});

it('records a failing attempt as not passed, announcing nothing', function (): void {
    // Submit the wrong answer
    enrollInFreeCourse('learner');
    $this->actingAs(enrollmentUser('learner'));
    $response = $this->from('/lms_lessons/free-lesson')->post('/!/aether-lms/quiz/quiz', ['q1' => 'Wrong']);

    // Expect one failed attempt and a failing result
    $attempt = mustBe(QuizAttempt::class, QuizAttempt::query()->sole(), 'attempt');
    expect([$attempt->percentage, $attempt->passed, $attempt->pending_review])->toBe([0.0, false, false]);
    Event::assertNotDispatched(QuizPassed::class);
    $response->assertSessionHas(QuizController::resultKey('quiz'), fn (array $result): bool => $result['status'] === 'failed');
});

it('refuses a submission past the attempt limit, and says why in place of the form', function (): void {
    // Submit three times against a limit of two
    enrollInFreeCourse('learner');
    $this->actingAs(enrollmentUser('learner'));
    $this->from('/lms_lessons/free-lesson')->post('/!/aether-lms/quiz/quiz', ['q1' => 'Wrong']);
    $this->from('/lms_lessons/free-lesson')->post('/!/aether-lms/quiz/quiz', ['q1' => 'Wrong']);
    $third = $this->from('/lms_lessons/free-lesson')->post('/!/aether-lms/quiz/quiz', ['q1' => 'Right']);

    // Expect two attempts, the third refused, and the tag showing why with no form
    expect(QuizAttempt::query()->count())->toBe(2);
    $third->assertRedirect('/lms_lessons/free-lesson')
        ->assertSessionHas(QuizController::resultKey('quiz'), ['status' => 'refused', 'refusal' => 'limit-reached']);
    $html = renderQuizTag('quiz');
    expect($html)->toContain('You have used every attempt this quiz allows')
        ->and($html)->toContain('You have used 2 of 2 attempts; 0 remain.')
        ->and($html)->not->toContain('<form');
});

it('refuses a user who is not enrolled in the course, recording nothing', function (): void {
    // Submit as a signed-in user with no enrollment
    $this->actingAs(enrollmentUser('stranger'));
    $response = $this->from('/lms_lessons/free-lesson')->post('/!/aether-lms/quiz/quiz', ['q1' => 'Right']);

    // Expect the explanation page and no attempt, and the tag offering enrollment instead of the form
    $response->assertForbidden()->assertSee('Enroll in the course to view its lessons and topics.');
    expect(QuizAttempt::query()->count())->toBe(0);
    $html = renderQuizTag('quiz');
    expect($html)->toContain('Enroll in the course to take it.')
        ->and($html)->not->toContain('lms-quiz__form');
});

it('sends a visitor to sign in, recording nothing', function (): void {
    // Submit without signing in
    $response = $this->from('/lms_lessons/free-lesson')->post('/!/aether-lms/quiz/quiz', ['q1' => 'Right']);

    // Expect a redirect to sign in, back to the lesson, and no attempt; the tag shows a sign-in link
    $response->assertRedirect('/login?redirect=%2Flms_lessons%2Ffree-lesson');
    expect(QuizAttempt::query()->count())->toBe(0)
        ->and(renderQuizTag('quiz'))->toContain('to take this quiz.');
});

it('lets staff, and anyone signed in on an open course, take a quiz without enrolling', function (string $user, bool $super, string $quiz): void {
    // Submit without an enrollment
    $this->actingAs(enrollmentUser($user, $super));
    $response = $this->from('/somewhere')->post("/!/aether-lms/quiz/{$quiz}", ['q1' => 'Right', 'q2' => 'Because.']);

    // Expect the attempt recorded
    $response->assertRedirect('/somewhere');

    expect(QuizAttempt::query()->count())->toBe(1);
})->with([
    'staff on a free course' => ['staff', true, 'quiz'],
    'a learner on an open course' => ['learner', false, 'written'],
]);

it('records an attempt at a quiz with a free-text question as pending review, not passed, keeping the written answer', function (): void {
    // Answer every question right
    $this->actingAs(enrollmentUser('learner'));
    $response = $this->from('/lms_courses/open')->post('/!/aether-lms/quiz/written', ['q1' => 'Right', 'q2' => 'Because it is.']);

    // Expect a pending attempt that is not a pass, no pass announced, the written answer kept, and a pending result
    $attempt = mustBe(QuizAttempt::class, QuizAttempt::query()->sole(), 'attempt');
    expect([$attempt->percentage, $attempt->passed, $attempt->pending_review, $attempt->answers])
        ->toBe([100.0, false, true, ['q1' => 'Right', 'q2' => 'Because it is.']]);
    Event::assertNotDispatched(QuizPassed::class);
    $response->assertSessionHas(QuizController::resultKey('written'), fn (array $result): bool => $result['status'] === 'pending');

    // Expect the tag to say the result waits for review
    session()->flash(QuizController::resultKey('written'), session(QuizController::resultKey('written')));
    expect(renderQuizTag('written'))->toContain('Your answers are waiting for review.');
});

it('sends a submission from another host back to the course rather than there', function (): void {
    // Submit with a referrer on another host
    enrollInFreeCourse('learner');
    $this->actingAs(enrollmentUser('learner'));
    $response = $this->withHeader('referer', 'https://elsewhere.example/page')->post('/!/aether-lms/quiz/quiz', ['q1' => 'Right']);

    // Expect the course page, not the other host
    $response->assertRedirect('/lms_courses/free');
});

it('answers 404 when quizzes are off, the id names no quiz, or its course is not live', function (string $case): void {
    // Set up the case
    $quiz = 'quiz';
    match ($case) {
        'quizzes off' => config()->set('aether-lms.features.quizzes', false),
        'unknown quiz' => $quiz = 'nothing',
        'draft course' => enrollmentCourse('free', 'free', published: false),
        'a lesson, not a quiz' => $quiz = 'free-lesson',
        default => throw new LogicException("No case {$case}"),
    };

    // Submit as staff, who could otherwise take any quiz
    $this->actingAs(enrollmentUser('staff', true));
    $response = $this->post("/!/aether-lms/quiz/{$quiz}", ['q1' => 'Right']);

    // Expect not found, no attempt, and an empty tag
    $response->assertNotFound();
    expect(QuizAttempt::query()->count())->toBe(0)
        ->and(renderQuizTag($quiz))->toBe('');
})->with(['quizzes off', 'unknown quiz', 'draft course', 'a lesson, not a quiz']);

it('renders each choice question through the form-settings quiz field, with the answer labels only', function (): void {
    // Render the quiz for an enrolled learner
    enrollInFreeCourse('learner');
    $this->actingAs(enrollmentUser('learner'));
    $html = renderQuizTag('quiz');

    // Expect a form posting to the quiz route, a radio input per answer, and none of the answer key
    expect($html)->toContain('action="http://localhost/!/aether-lms/quiz/quiz"')
        ->and($html)->toContain('name="q1"')
        ->and($html)->toContain('value="Right"')
        ->and($html)->toContain('value="Wrong"')
        ->and($html)->not->toContain('is_correct')
        ->and($html)->not->toContain('Right is right.');
});

it('renders a free-text question as a textarea', function (): void {
    // Render the open course's quiz for a signed-in user
    $this->actingAs(enrollmentUser('learner'));
    $html = renderQuizTag('written');

    // Expect a textarea named for the question
    expect($html)->toMatch('/<textarea[^>]*name="q2"/');
});
