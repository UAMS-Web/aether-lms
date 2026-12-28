<?php

declare(strict_types=1);

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\Lms\Events\QuizPassed;
use UAMSWeb\Aether\Lms\Quizzes\QuizController;
use UAMSWeb\Aether\Lms\Quizzes\QuizTaking;
use UAMSWeb\Aether\Lms\Quizzes\Quizzes;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;
use UAMSWeb\Aether\Lms\Records\QuizAttempt;
use UAMSWeb\Aether\Lms\Structure\Structure;
use UAMSWeb\Aether\Lms\Tags\LmsQuiz;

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

it('counts attempts against the limit as it now stands, and treats a stored limit of 0 as none', function (int $limit, bool $taken): void {
    // Record two attempts, then set the quiz's limit
    enrollInFreeCourse('learner');
    $this->actingAs(enrollmentUser('learner'));
    $this->from('/lms_lessons/free-lesson')->post('/!/aether-lms/quiz/quiz', ['q1' => 'Wrong']);
    $this->from('/lms_lessons/free-lesson')->post('/!/aether-lms/quiz/quiz', ['q1' => 'Wrong']);
    $quiz = mustBe(Entry::class, Statamic\Facades\Entry::find('quiz'), 'quiz');
    $quiz->set('attempt_limit', $limit);
    $quiz->save();

    // Submit once more
    $this->from('/lms_lessons/free-lesson')->post('/!/aether-lms/quiz/quiz', ['q1' => 'Right']);

    // Expect the third attempt taken only when the limit allows it
    expect(QuizAttempt::query()->count())->toBe($taken ? 3 : 2);
})->with([
    'lowered below the attempts made' => [1, false],
    'stored as 0' => [0, true],
]);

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

it('gives a visitor a sign-in link that comes back to the page the quiz is on', function (): void {
    // Render the tag on a lesson page reached with a query
    app()->instance('request', Request::create('/lms_lessons/free-lesson?page=2'));

    // Expect the link to carry the path and query
    expect(renderQuizTag('quiz'))->toContain('href="/login?redirect=%2Flms_lessons%2Ffree-lesson%3Fpage%3D2"');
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
        'a draft lesson as owner' => outlineEntry(Structure::LESSONS, 'free-lesson', ['course' => 'free'], published: false),
        'a missing owner' => outlineEntry(Quizzes::COLLECTION, 'quiz', ['title' => 'Check-in', 'owner' => 'gone', 'pass_percent' => 80]),
        'another quiz as owner' => outlineEntry(Quizzes::COLLECTION, 'quiz', ['title' => 'Check-in', 'owner' => 'written', 'pass_percent' => 80]),
        default => throw new LogicException("No case {$case}"),
    };

    // Submit as staff, who could otherwise take any quiz
    $this->actingAs(enrollmentUser('staff', true));
    $response = $this->post("/!/aether-lms/quiz/{$quiz}", ['q1' => 'Right']);

    // Expect not found, no attempt, and an empty tag
    $response->assertNotFound();
    expect(QuizAttempt::query()->count())->toBe(0)
        ->and(renderQuizTag($quiz))->toBe('');
})->with(['quizzes off', 'unknown quiz', 'draft course', 'a lesson, not a quiz', 'a draft lesson as owner', 'a missing owner', 'another quiz as owner']);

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
        ->and($html)->toContain('<legend class="lms-quiz__question-text">Pick the right one</legend>')
        ->and($html)->not->toContain('is_correct')
        ->and($html)->not->toContain('Right is right.');
});

it("labels a free-text question's field with the question, where a choice question has a legend", function (): void {
    // Render the open course's quiz, which has both kinds, for a signed-in user
    $this->actingAs(enrollmentUser('learner'));
    $html = renderQuizTag('written');

    // Expect the written question's text as the label of its textarea, so it has an accessible name
    expect($html)->toContain('<label class="lms-quiz__question-text" for="aether-lms-quiz-written-q2-field">Explain why</label>')
        ->and($html)->toMatch('/<textarea\s+id="aether-lms-quiz-written-q2-field"/')
        ->and($html)->toContain('<legend class="lms-quiz__question-text">Pick the right one</legend>');
});

it('sends a page carrying the quiz uncacheable, whatever course it is on and whether enrollment is on', function (bool $enrollment): void {
    // Put the quiz on the open course's lesson, whose page the guard otherwise passes through, and leave the topic without it
    config()->set('aether-lms.features.enrollment', $enrollment);
    $lesson = mustBe(Entry::class, Statamic\Facades\Entry::find('open-lesson'), 'lesson');
    $lesson->template('lms-fixture-quiz');
    $lesson->save();

    // Ask for both pages as a signed-in learner
    $this->actingAs(enrollmentUser('learner'));
    $withQuiz = $this->get('/lms_lessons/open-lesson');
    $withoutQuiz = $this->get('/lms_topics/open-topic');

    // Expect only the page with the quiz marked uncacheable and private
    $withQuiz->assertOk()->assertSee('Submit answers')
        ->assertHeader('X-Statamic-Uncacheable', 'true')
        ->assertHeader('Cache-Control', 'no-store, private');
    $withoutQuiz->assertOk()->assertHeaderMissing('X-Statamic-Uncacheable');
})->with(['enrollment on' => true, 'enrollment off' => false]);

it('refuses an answer in the wrong shape or too long, using no attempt', function (array $answers, string $field): void {
    // Submit the answers as a signed-in learner on the open course
    $this->actingAs(enrollmentUser('learner'));
    $response = $this->from('/lms_courses/open')->post('/!/aether-lms/quiz/written', $answers);

    // Expect a return to the page with the error on that question, and no attempt
    $response->assertRedirect('/lms_courses/open')->assertSessionHasErrors([$field], null, 'aether-lms-quiz');
    expect(QuizAttempt::query()->count())->toBe(0);

    // Expect the tag to show the error beside the question
    session()->put('errors', session('errors'));
    $quiz = renderQuizTag('written');
    expect($quiz)->toContain('class="lms-quiz__error"')->not->toContain('The q1 ')->not->toContain('The q2 ');

    // Expect each field the error marks invalid to point at an error that is there
    preg_match_all('/aria-describedby="([^"]+)"/', $quiz, $described);
    expect($described[1])->not->toBe([]);
    foreach ($described[1] as $id) {
        expect($quiz)->toContain('id="'.$id.'"');
    }
})->with([
    'a nested free-text answer' => [['q1' => 'Right', 'q2' => ['a' => ['b' => 'c']]], 'q2'],
    'an over-long free-text answer' => [['q1' => 'Right', 'q2' => str_repeat('x', 10001)], 'q2'],
    'a list for a single-answer question' => [['q1' => ['Right'], 'q2' => 'Fine.'], 'q1'],
]);

it('returns a rejected submission from another host to the course, not there', function (): void {
    // Submit a nested answer with a referrer on another host
    $this->actingAs(enrollmentUser('learner'));
    $response = $this->withHeader('referer', 'https://elsewhere.example/page')->post('/!/aether-lms/quiz/written', ['q1' => ['Right'], 'q2' => 'Fine.']);

    // Expect the course page
    $response->assertRedirect('/lms_courses/open');
});

it('takes a list of labels for a checkbox question, and refuses anything else in it', function (mixed $answer, bool $taken): void {
    // A quiz on the open course with one checkbox question
    outlineEntry(Quizzes::COLLECTION, 'boxes', ['title' => 'Boxes', 'owner' => 'open', 'pass_percent' => 50, 'questions' => [
        ['id' => 'q1', 'type' => 'choice', 'enabled' => true, 'question' => 'Pick both', 'question_fieldtype' => 'checkboxes', 'weighted_score_query' => false, 'options' => [
            ['id' => 'a', 'is_correct' => true, 'label' => 'A'],
            ['id' => 'b', 'is_correct' => true, 'label' => 'B'],
        ]],
    ]]);

    // Submit the answer
    $this->actingAs(enrollmentUser('learner'));
    $this->from('/lms_courses/open')->post('/!/aether-lms/quiz/boxes', ['q1' => $answer]);

    // Expect it taken or refused
    expect(QuizAttempt::query()->count())->toBe($taken ? 1 : 0);
})->with([
    'a list of labels' => [['A', 'B'], true],
    'a list with the blank entry the checkbox view sends' => [['', 'A'], true],
    'only the blank entry' => [[''], true],
    'a nested list' => [[['A']], false],
]);

it('refuses a submission whose lock it cannot take in time, recording nothing', function (): void {
    // Load the quiz and the service, then make every lock time out
    $quiz = mustBe(Entry::class, Statamic\Facades\Entry::find('written'), 'quiz');
    $taking = app(QuizTaking::class);
    $user = enrollmentUser('learner');
    $lock = Mockery::mock(Lock::class);
    $lock->shouldReceive('block')->once()->with(5)->andThrow(new LockTimeoutException);
    Cache::shouldReceive('lock')->once()->andReturn($lock);

    // Submit through the service
    $outcome = $taking->submit($quiz, $user, ['q1' => 'Right']);

    // Expect the busy refusal and no attempt
    expect($outcome['refusal'])->toBe('busy')
        ->and(QuizAttempt::query()->count())->toBe(0);
});

it('renders a free-text question as a textarea', function (): void {
    // Render the open course's quiz for a signed-in user
    $this->actingAs(enrollmentUser('learner'));
    $html = renderQuizTag('written');

    // Expect a textarea named for the question
    expect($html)->toMatch('/<textarea[^>]*name="q2"/');
});

it('gives every question field, label and error its own id when two quizzes on one page share a handle', function (): void {
    // A second quiz on the open course whose questions have the same handles as the first's, and an error left on each
    outlineEntry(Quizzes::COLLECTION, 'written-too', ['title' => 'Written too', 'owner' => 'open', 'pass_percent' => 50, 'questions' => [
        ['id' => 'q1', 'type' => 'choice', 'enabled' => true, 'question' => 'Pick again', 'question_fieldtype' => 'radio', 'weighted_score_query' => false, 'options' => [
            ['id' => 'a', 'is_correct' => true, 'label' => 'Right'],
        ]],
        ['id' => 'q2', 'type' => 'free_text', 'enabled' => true, 'question' => 'Explain again'],
    ]]);
    session()->put('errors', (new ViewErrorBag)->put(LmsQuiz::ERROR_BAG, new MessageBag(['q1' => 'Choose an answer.', 'q2' => 'Write an answer.'])));
    $this->actingAs(enrollmentUser('learner'));

    // Draw both quizzes on one page
    $html = (string) Antlers::parse('{{ lms_quiz quiz="written" }}{{ lms_quiz quiz="written-too" }}', [], trusted: true);

    // Expect no id twice, each label naming its own quiz's field, and each reference naming an id on the page
    preg_match_all('/\sid="([^"]+)"/', $html, $ids);
    preg_match_all('/\s(?:for|aria-describedby)="([^"]+)"/', $html, $references);
    expect($ids[1])->toBe(array_values(array_unique($ids[1])))
        ->and(array_diff(explode(' ', implode(' ', $references[1])), $ids[1]))->toBe([])
        ->and($html)->toContain('<label class="lms-quiz__question-text" for="aether-lms-quiz-written-q2-field">Explain why</label>')
        ->and($html)->toContain('<label class="lms-quiz__question-text" for="aether-lms-quiz-written-too-q2-field">Explain again</label>')
        ->and($html)->toContain('id="aether-lms-quiz-written-q2-field-error"')
        ->and($html)->toContain('id="aether-lms-quiz-written-too-q2-field-error"')
        ->and(count($ids[1]))->toBeGreaterThan(6);
});

it('builds a field id only from characters an id holds', function (): void {
    $quiz = mustBe(Entry::class, Statamic\Facades\Entry::find('quiz'), 'quiz');
    $quiz->id('a b.c_d/é');

    expect(LmsQuiz::fieldId($quiz, 'question_1'))->toBe('aether-lms-quiz-a-b-c-d-question-1-field');
});
