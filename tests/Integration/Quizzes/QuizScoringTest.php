<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Statamic\Entries\Entry;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\Form as Forms;
use Statamic\Fields\Blueprint as StatamicBlueprint;
use Statamic\Forms\Form;
use UAMSWeb\Aether\Forms\Settings\Scoring\QuizScorer;
use UAMSWeb\Aether\Lms\Quizzes\QuizScore;
use UAMSWeb\Aether\Lms\Quizzes\QuizScoring;
use UAMSWeb\Aether\Lms\Quizzes\Quizzes;

/**
 * Scoring a set of answers to a quiz entry with aether-form-settings' scorer.
 *
 * @command  vendor/bin/pest tests/Integration/Quizzes/QuizScoringTest.php
 */
beforeEach(function (): void {
    // Give this test its own content and blueprint directories, and the quiz collection
    $this->contentDirectory = isolateContent();
    Blueprint::setDirectory(mustBeString($this->contentDirectory, 'the content directory').'/blueprints');
    Collection::make(Quizzes::COLLECTION)->save();
});

afterEach(function (): void {
    File::deleteDirectory(mustBeString($this->contentDirectory, 'the content directory'));
});

/**
 * A choice question as the quiz blueprint stores it.
 *
 * @param  string  $id  The row id its answers are keyed by.
 * @param  string  $answeredWith  `radio`, `select` or `checkboxes`.
 * @param  array<string, bool|float>  $answers  Each answer label, with whether it is correct, or its weight when weighted.
 * @param  bool  $weighted  Whether answers carry weights.
 * @return array<string, mixed> The stored row.
 */
function choiceQuestion(string $id, string $answeredWith, array $answers, bool $weighted = false): array
{
    $options = [];
    foreach ($answers as $label => $mark) {
        $options[] = ['id' => "{$id}-{$label}", 'label' => (string) $label, 'is_correct' => $weighted ? $mark > 0 : $mark, 'weighted_score' => $weighted ? $mark : null];
    }

    return ['id' => $id, 'type' => 'choice', 'enabled' => true, 'question' => "Question {$id}", 'question_fieldtype' => $answeredWith, 'weighted_score_query' => $weighted, 'options' => $options];
}

/**
 * A quiz entry, made in memory.
 *
 * @param  list<array<string, mixed>>  $questions  The stored question rows.
 * @param  array<string, mixed>  $data  Any other values.
 * @return Entry The quiz.
 */
function quizEntry(array $questions, array $data = []): Entry
{
    $quiz = mustBe(Entry::class, Entries::make(), 'quiz entry');
    $quiz->collection(Quizzes::COLLECTION);
    $quiz->data($data + ['title' => 'Quiz', 'owner' => ['lesson-1'], 'pass_percent' => 80, 'questions' => $questions]);

    return $quiz;
}

/**
 * Score answers to a quiz through the add-on.
 *
 * @param  Entry  $quiz  The quiz.
 * @param  array<string, mixed>  $answers  The answers by question id.
 * @return QuizScore The score.
 */
function scoreQuiz(Entry $quiz, array $answers): QuizScore
{
    return mustBe(QuizScoring::class, app(QuizScoring::class), 'quiz scoring')->score($quiz, $answers);
}

/**
 * The same questions as a saved aether-form-settings quiz form, so its scorer can be compared.
 *
 * @param  list<array<string, mixed>>  $questions  The stored question rows; choice rows only.
 * @param  float  $passPercent  The form's pass percentage.
 * @return Form The form.
 */
function equivalentForm(array $questions, float $passPercent): Form
{
    // Save a form blueprint whose quiz fields mirror the questions, configured as the quiz fieldtype stores them
    $fields = [];
    foreach ($questions as $question) {
        $fields[] = ['handle' => $question['id'], 'field' => [
            'type' => 'quiz',
            'question_fieldtype' => $question['question_fieldtype'],
            'weighted_score_query' => $question['weighted_score_query'],
            'options' => $question['options'],
        ]];
    }

    $blueprint = mustBe(StatamicBlueprint::class, Blueprint::make('scored'), 'form blueprint');
    $blueprint->setNamespace('forms');
    $blueprint->setContents(['fields' => $fields]);
    $blueprint->save();

    // Make the form, with the pass percentage the scorer reads
    $form = mustBe(Form::class, Forms::make('scored'), 'form');
    $form->set('quiz_pass_percent', $passPercent);

    return $form;
}

it('scores a single-choice question one point when right and none when wrong', function (string $answeredWith, string $answer, float $percent): void {
    // Make a quiz with one single-answer question
    $quiz = quizEntry([choiceQuestion('q1', $answeredWith, ['Right' => true, 'Wrong' => false])]);

    // Score the answer
    $score = scoreQuiz($quiz, ['q1' => $answer]);

    // Expect the point, the percentage and the outcome
    expect($score->score)->toBe($percent / 100)
        ->and($score->maxScore)->toBe(1.0)
        ->and($score->percent)->toBe($percent)
        ->and($score->status())->toBe($percent === 100.0 ? 'passed' : 'failed');
})->with([
    'radio, right' => ['radio', 'Right', 100.0],
    'radio, wrong' => ['radio', 'Wrong', 0.0],
    'drop-down, right' => ['select', 'Right', 100.0],
    'drop-down, wrong' => ['select', 'Wrong', 0.0],
]);

it('scores a multiple-choice question only when every correct answer and no wrong one is given', function (array $answer, float $percent): void {
    // Make a quiz with one checkbox question that has two correct answers
    $quiz = quizEntry([choiceQuestion('q1', 'checkboxes', ['A' => true, 'B' => true, 'C' => false])]);

    // Score the answer
    $score = scoreQuiz($quiz, ['q1' => $answer]);

    // Expect the percentage
    expect($score->percent)->toBe($percent);
})->with([
    'both correct' => [['A', 'B'], 100.0],
    'one correct missing' => [['A'], 0.0],
    'a wrong one added' => [['A', 'B', 'C'], 0.0],
    'nothing given' => [[], 0.0],
]);

it('returns the percentage the aether-form-settings scorer returns for the same questions', function (array $answers): void {
    // Make a quiz of single, multiple and weighted questions, and the same questions as a quiz form
    $questions = [
        choiceQuestion('q1', 'radio', ['Right' => true, 'Wrong' => false]),
        choiceQuestion('q2', 'checkboxes', ['A' => true, 'B' => true, 'C' => false]),
        choiceQuestion('q3', 'select', ['Yes' => true, 'No' => false]),
        choiceQuestion('q4', 'checkboxes', ['Best' => 3.0, 'Good' => 1.5, 'Bad' => -1.0], weighted: true),
    ];
    $quiz = quizEntry($questions);
    $form = equivalentForm($questions, 80.0);

    // Score the answers both ways
    $answers = mustBeStringKeyed($answers, 'answers');
    $ours = scoreQuiz($quiz, $answers);
    $theirs = app(QuizScorer::class)->score($form, $answers);

    // Expect the same points, maximum, percentage and pass
    expect($ours->score)->toBe($theirs->score)
        ->and($ours->maxScore)->toBe($theirs->maxScore)
        ->and($ours->percent)->toBe($theirs->rawPercent)
        ->and($ours->passed)->toBe($theirs->pass);
})->with([
    'all right' => [['q1' => 'Right', 'q2' => ['A', 'B'], 'q3' => 'Yes', 'q4' => ['Best', 'Good']]],
    'mixed' => [['q1' => 'Wrong', 'q2' => ['A', 'B'], 'q3' => 'Yes', 'q4' => ['Good', 'Bad']]],
    'none' => [[]],
    'an unknown answer' => [['q1' => 'Elsewhere', 'q2' => ['A', 'B', 'Z'], 'q4' => ['Best']]],
]);

it('passes an 80 percent pass mark at 80 and fails it at 79.9', function (string $answer, bool $passed): void {
    // Make a quiz whose one weighted question can earn 79.9 or 80 of 100 points
    $quiz = quizEntry([choiceQuestion('q1', 'radio', ['Full' => 100.0, 'Eighty' => 80.0, 'Nearly' => 79.9], weighted: true)]);

    // Score the answer
    $score = scoreQuiz($quiz, ['q1' => $answer]);

    // Expect the pass or fail
    expect($score->passed)->toBe($passed)
        ->and($score->status())->toBe($passed ? 'passed' : 'failed');
})->with([
    'at 80' => ['Eighty', true],
    'at 79.9' => ['Nearly', false],
]);

it('reports a quiz with a free-text question pending review, scored on its choice questions only', function (string $answer): void {
    // Make a quiz of one choice question and one free-text question
    $quiz = quizEntry([
        choiceQuestion('q1', 'radio', ['Right' => true, 'Wrong' => false]),
        ['id' => 'q2', 'type' => 'free_text', 'enabled' => true, 'question' => 'Explain'],
    ]);

    // Score an answer to each
    $score = scoreQuiz($quiz, ['q1' => $answer, 'q2' => 'Because.']);

    // Expect the free-text question left out of the score, and the outcome pending
    expect($score->maxScore)->toBe(1.0)
        ->and($score->pendingReview)->toBeTrue()
        ->and($score->status())->toBe('pending');
})->with(['Right', 'Wrong']);

it('gives the letter grade the percentage meets', function (string $answer, string $grade): void {
    // Make a quiz with grades
    $quiz = quizEntry(
        [choiceQuestion('q1', 'radio', ['Full' => 100.0, 'Most' => 85.0, 'Some' => 40.0], weighted: true)],
        ['grades' => [['text' => 'A', 'value' => 90], ['text' => 'B', 'value' => 80]]],
    );

    // Score the answer
    $score = scoreQuiz($quiz, ['q1' => $answer]);

    // Expect the grade
    expect($score->grade)->toBe($grade);
})->with([
    'A' => ['Full', 'A'],
    'B' => ['Most', 'B'],
    'none met' => ['Some', ''],
]);

it('keys a question saved with a blank row id by its place, and skips a disabled question', function (): void {
    // Make a quiz whose first question has a blank id and whose second is disabled
    $first = ['id' => ''] + choiceQuestion('q1', 'radio', ['Right' => true, 'Wrong' => false]);
    $second = ['enabled' => false] + choiceQuestion('q2', 'radio', ['Right' => true, 'Wrong' => false]);
    $quiz = quizEntry([$first, $second]);

    // Score an answer to the first by its place
    $score = scoreQuiz($quiz, ['question_1' => 'Right']);

    // Expect one question, answered right
    expect(array_keys(QuizScoring::questions($quiz)))->toBe(['question_1'])
        ->and($score->maxScore)->toBe(1.0)
        ->and($score->percent)->toBe(100.0);
});

it('keys questions by the row id handle the site configures', function (): void {
    // Configure another row id handle, and store the question's id under it
    config()->set('statamic.system.row_id_handle', 'row_id');
    $question = choiceQuestion('q1', 'radio', ['Right' => true, 'Wrong' => false]);
    unset($question['id']);
    $quiz = quizEntry([['row_id' => 'q1'] + $question]);

    // Score an answer keyed by that id
    $score = scoreQuiz($quiz, ['q1' => 'Right']);

    // Expect it found
    expect($score->percent)->toBe(100.0);
});

it('passes the answer explanation of a question to the scorer, and none when it is blank', function (string $explanation, ?string $expected): void {
    // Make a quiz whose question carries an explanation
    $quiz = quizEntry([['answer_explanation' => $explanation] + choiceQuestion('q1', 'radio', ['Right' => true, 'Wrong' => false])]);

    // Score it
    $score = scoreQuiz($quiz, ['q1' => 'Wrong']);

    // Expect the explanation on the question's result
    expect($score->results->questions[0]->explanation ?? null)->toBe($expected);
})->with([
    'given' => ['Because it is.', 'Because it is.'],
    'blank' => ['  ', null],
]);

it('weighs a question whose weighting toggle is stored as 1, as the scorer reads it', function (): void {
    // Make a quiz whose weighted question stores its toggle as an integer
    $quiz = quizEntry([['weighted_score_query' => 1] + choiceQuestion('q1', 'radio', ['Full' => 100.0, 'Half' => 50.0], weighted: true)]);

    // Score the half answer
    $score = scoreQuiz($quiz, ['q1' => 'Half']);

    // Expect weighted points rather than one for a correct answer
    expect($score->score)->toBe(50.0)
        ->and($score->maxScore)->toBe(100.0);
});

it('fails a quiz with no pass mark, and scores a quiz with no questions as zero', function (): void {
    // Make a quiz without a pass mark or questions
    $quiz = quizEntry([], ['pass_percent' => null, 'questions' => null]);

    // Score it
    $score = scoreQuiz($quiz, []);

    // Expect nothing earned, not passed, not pending
    expect($score->maxScore)->toBe(0.0)
        ->and($score->passed)->toBeFalse()
        ->and($score->status())->toBe('failed');
});
