<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Fields\Blueprint as StatamicBlueprint;
use Statamic\Fields\BlueprintRepository;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Statamic\Fields\Validator;
use UAMSWeb\Aether\Lms\Features;
use UAMSWeb\Aether\Lms\Quizzes\Quizzes;

/**
 * The quiz blueprint the add-on serves, and the feature switches that decide whether it is served.
 *
 * @command  vendor/bin/pest tests/Integration/Quizzes/QuizBlueprintTest.php
 */
beforeEach(function (): void {
    $this->contentDirectory = isolateContent();
});

afterEach(function (): void {
    File::deleteDirectory(mustBeString($this->contentDirectory, 'the content directory'));
});

/**
 * Validate values against the served quiz blueprint and return the field errors.
 *
 * @param  array<string, mixed>  $values  The submitted values.
 * @return array<string, list<string>> The errors by field, empty when the values pass.
 */
function quizErrors(array $values): array
{
    $collection = mustBe(StatamicCollection::class, Collection::make(Quizzes::COLLECTION), 'quiz collection');
    $blueprint = mustBe(StatamicBlueprint::class, $collection->entryBlueprint('quiz'), 'quiz blueprint');

    try {
        $fields = mustBe(Fields::class, $blueprint->fields()->addValues($values), 'fields');
        mustBe(Validator::class, $fields->validator(), 'validator')->validate();
    } catch (ValidationException $validationException) {
        /** @var array<string, list<string>> */
        return $validationException->errors();
    }

    return [];
}

/**
 * A complete quiz, as the Control Panel would submit it.
 *
 * @return array<string, mixed> The values.
 */
function validQuiz(): array
{
    return [
        'title' => 'Check-in',
        'owner' => ['lesson-1'],
        'pass_percent' => 80,
        'questions' => [
            [
                'id' => 'q1',
                'type' => 'choice',
                'enabled' => true,
                'question' => 'Pick one',
                'question_fieldtype' => 'radio',
                'weighted_score_query' => false,
                'options' => [
                    ['id' => 'a', 'is_correct' => true, 'label' => 'Right'],
                    ['id' => 'b', 'is_correct' => false, 'label' => 'Wrong'],
                ],
            ],
        ],
    ];
}

it('saves a quiz with questions, a pass mark and an owner', function (): void {
    // Expect the complete quiz accepted
    expect(quizErrors(validQuiz()))->toBe([]);
});

it('requires an owner and a pass mark', function (string $field): void {
    // Submit the quiz without the field
    $values = validQuiz();
    unset($values[$field]);

    // Expect the field reported
    expect(quizErrors($values))->toHaveKey($field);
})->with(['owner', 'pass_percent']);

it('keeps the pass mark a percentage, and the attempt limit at least one', function (string $field, mixed $value): void {
    // Submit the quiz with the value out of range
    $values = [$field => $value] + validQuiz();

    // Expect the field reported
    expect(quizErrors($values))->toHaveKey($field);
})->with([
    'pass mark below 0' => ['pass_percent', -1],
    'pass mark above 100' => ['pass_percent', 100.5],
    'attempt limit of 0' => ['attempt_limit', 0],
]);

it('requires a choice question to mark the right number of correct answers', function (string $answeredWith, array $correct, ?string $error): void {
    // A toggle counts as on when the scorer would count it: true, 1 or '1'
    // Submit the quiz with one question answered that way, marking the given answers correct
    $values = validQuiz();
    $question = mustBeArray(mustBeArray($values['questions'], 'questions')[0], 'question');
    $question['question_fieldtype'] = $answeredWith;
    $question['options'] = [
        ['id' => 'a', 'is_correct' => $correct[0], 'label' => 'One'],
        ['id' => 'b', 'is_correct' => $correct[1], 'label' => 'Two'],
    ];
    $values['questions'] = [$question];

    // Expect the error on that question's answers, or none
    $errors = quizErrors($values);
    expect($errors['questions.0.options'] ?? null)->toBe($error === null ? null : [$error]);
})->with([
    'radio, one' => ['radio', [true, false], null],
    'radio, none' => ['radio', [false, false], 'Exactly one answer must be marked as correct.'],
    'drop-down, two' => ['select', [true, true], 'Exactly one answer must be marked as correct.'],
    'checkboxes, two' => ['checkboxes', [true, true], null],
    'checkboxes, one' => ['checkboxes', [false, true], null],
    'checkboxes, none' => ['checkboxes', [false, false], 'At least one answer must be marked as correct.'],
    'radio, one marked as 1' => ['radio', ['1', false], null],
    'radio, one marked and one as 1' => ['radio', [true, 1], 'Exactly one answer must be marked as correct.'],
    'radio, one marked and one as another string' => ['radio', [true, 'yes'], null],
]);

it('refuses a choice question with no answers at all', function (): void {
    // Submit the quiz with a choice question that has no answers key
    $values = validQuiz();
    $question = mustBeArray(mustBeArray($values['questions'], 'questions')[0], 'question');
    unset($question['options']);
    $values['questions'] = [$question];

    // Expect the answers reported
    expect(quizErrors($values))->toHaveKey('questions.0.options');
});

it('requires the weight of each answer when a question is weighted, and only then', function (bool $weighted, ?float $weight, bool $refused): void {
    // Submit the quiz with one question, weighted or not, whose correct answer has the given weight
    $values = validQuiz();
    $question = mustBeArray(mustBeArray($values['questions'], 'questions')[0], 'question');
    $question['weighted_score_query'] = $weighted;
    $question['options'] = [
        ['id' => 'a', 'is_correct' => true, 'label' => 'One', 'weighted_score' => $weight],
        ['id' => 'b', 'is_correct' => false, 'label' => 'Two', 'weighted_score' => 0],
    ];
    $values['questions'] = [$question];

    // Expect the missing weight reported only for a weighted question
    expect(quizErrors($values)['questions.0.options'] ?? null)->toBe($refused ? ['Every answer to a weighted question needs a weighted score.'] : null);
})->with([
    'weighted, no weight' => [true, null, true],
    'weighted, a weight' => [true, 2.0, false],
    'unweighted, no weight' => [false, null, false],
]);

it('lets an owner be a course, lesson or topic, and only one', function (): void {
    // Read the owner field's configuration
    $collection = mustBe(StatamicCollection::class, Collection::make(Quizzes::COLLECTION), 'quiz collection');
    $owner = mustBe(Field::class, mustBe(StatamicBlueprint::class, $collection->entryBlueprint('quiz'), 'quiz blueprint')->field('owner'), 'owner field');
    $config = $owner->config();

    // Expect the three structure collections and one item
    expect($config['collections'] ?? null)->toBe(['lms_courses', 'lms_lessons', 'lms_topics'])
        ->and($config['max_items'] ?? null)->toBe(1);
});

it('serves the quiz blueprint only when both the structure and quizzes features are on', function (bool $structure, bool $quizzes, bool $served): void {
    // Start from an empty blueprint repository with the switches set
    Blueprint::swap(new BlueprintRepository);
    config()->set('aether-lms.features.'.Features::STRUCTURE, $structure);
    config()->set('aether-lms.features.'.Features::QUIZZES, $quizzes);

    // Register the blueprint
    $registered = Quizzes::registerBlueprints();

    // Expect it registered only with both on
    expect($registered)->toBe($served)
        ->and(Blueprint::getAdditionalNamespaces()->all())->toBe($served ? ['collections.lms_quizzes' => Quizzes::blueprintPath()] : []);
})->with([
    'both on' => [true, true, true],
    'quizzes off' => [true, false, false],
    'structure off' => [false, true, false],
]);
