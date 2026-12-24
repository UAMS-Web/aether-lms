<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Quizzes;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Requires a choice question's answers to mark the correct ones: exactly one
 * for a single-answer question, at least one for a checkbox question; and, when
 * the question is weighted, a numeric weight on every answer.
 *
 * aether-form-settings' `QuizAnswerValidation` holds a form's quiz field to the
 * same counts, but reads the answer style from the top of the data it is given,
 * and a quiz entry's questions are rows of a replicator; this rule reads it from
 * the row the answers belong to, and reports with that package's messages. The
 * weight check is here because Statamic's server-side validation does not
 * resolve a `$parent.` reference in a rule, so a `required_if` on the weight
 * field could not see whether its question is weighted. An answer without a
 * weight would otherwise score nothing and make the question worth nothing.
 */
final class MarkedAnswers implements DataAwareRule, ValidationRule
{
    /**
     * Run even when a question has no answers at all, as the quiz fieldtype's rule does.
     */
    public bool $implicit = true;

    /**
     * The data under validation.
     *
     * @var array<mixed>
     */
    private array $data = [];

    /**
     * Keep the data under validation, to read the question the answers belong to.
     *
     * @param  array<mixed>  $data  The data under validation.
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    /**
     * Fail when an answer to a weighted question has no weight, or the number of
     * answers marked correct does not suit the question.
     *
     * @param  string  $attribute  The answers' path, such as `questions.0.options`.
     * @param  mixed  $value  The answer rows.
     * @param  Closure(string, ?string=): mixed  $fail  Reports the failure.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Read how the question is answered, and whether it is weighted, from its own row
        $question = Arr::get($this->data, Str::beforeLast($attribute, '.'));
        $answeredWith = is_array($question) ? ($question['question_fieldtype'] ?? 'radio') : 'radio';
        $weighted = is_array($question) && self::isOn($question['weighted_score_query'] ?? false);

        // A weighted question needs a weight on every answer
        foreach (is_array($value) ? $value : [] as $answer) {
            if ($weighted && ! is_numeric(is_array($answer) ? ($answer['weighted_score'] ?? null) : null)) {
                $fail('Every answer to a weighted question needs a weighted score.');

                return;
            }
        }

        // Count the answers marked correct
        $marked = 0;
        foreach (is_array($value) ? $value : [] as $answer) {
            if (is_array($answer) && self::isOn($answer['is_correct'] ?? false)) {
                $marked++;
            }
        }

        // A checkbox question needs at least one, any other exactly one
        if ($answeredWith === 'checkboxes') {
            if ($marked < 1) {
                $fail(__('aether-form-settings::validation.quiz_answer.marked_correct.at_least_one'));
            }

            return;
        }

        if ($marked !== 1) {
            $fail(__('aether-form-settings::validation.quiz_answer.marked_correct.exactly_one'));
        }
    }

    /**
     * Whether a stored toggle is on, by the rule aether-form-settings' scorer uses.
     *
     * @param  mixed  $value  The stored toggle.
     * @return bool True for `true`, `1` or `'1'`.
     */
    private static function isOn(mixed $value): bool
    {
        return in_array($value, [true, 1, '1'], true);
    }
}
