<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Quizzes;

use Facades\Statamic\Fieldtypes\RowId;
use Statamic\Entries\Entry;
use Statamic\Facades\Blueprint;
use Statamic\Fields\Blueprint as StatamicBlueprint;
use Statamic\Forms\Form;
use UAMSWeb\Aether\Forms\Settings\Scoring\QuizScorer;

/**
 * Scores a set of answers to a quiz entry with aether-form-settings' `QuizScorer`.
 *
 * The scorer reads a form whose blueprint holds `quiz` fields, so each choice
 * question of the quiz becomes one such field, configured exactly as the `quiz`
 * fieldtype would be, on a form that exists only for the call and is never
 * saved. The quiz's pass mark and letter grades go to the form settings the
 * scorer reads them from. Free-text questions are left out of the score and
 * mark the result pending review.
 *
 * Answers are keyed by each question's replicator row id (under Statamic's
 * `row_id_handle`, `id` by default), or by `question_<n>`
 * (counting from 1) for a row saved without one; a choice answer is the label
 * of the answer given, or a list of labels for a checkbox question, as a quiz
 * form stores it.
 */
final readonly class QuizScoring
{
    /**
     * @param  QuizScorer  $scorer  The aether-form-settings scorer.
     */
    public function __construct(private QuizScorer $scorer) {}

    /**
     * Score a set of answers to a quiz.
     *
     * @param  Entry  $quiz  The quiz entry.
     * @param  array<string, mixed>  $answers  The answers, keyed by question.
     * @return QuizScore The score.
     */
    public function score(Entry $quiz, array $answers): QuizScore
    {
        // Turn each choice question into a quiz field, noting whether any question is free text
        $fields = [];
        $pendingReview = false;
        foreach (self::questions($quiz) as $handle => $question) {
            if (($question['type'] ?? null) === 'free_text') {
                $pendingReview = true;

                continue;
            }

            if (($question['type'] ?? null) === 'choice') {
                $fields[$handle] = self::choiceField($question);
            }
        }

        // Score the answers on a form that carries those fields and the quiz's pass mark and grades
        $form = self::form(Blueprint::makeFromFields($fields), $quiz);
        $results = $this->scorer->score($form, $answers);

        return new QuizScore(
            score: $results->score,
            maxScore: $results->maxScore,
            percent: $results->rawPercent,
            grade: $results->grade,
            passed: $results->pass === true,
            pendingReview: $pendingReview,
            results: $results,
        );
    }

    /**
     * A quiz's questions, keyed by the handle their answers are submitted under.
     *
     * @param  Entry  $quiz  The quiz entry.
     * @return array<string, array<mixed>> Each enabled question's stored values.
     */
    public static function questions(Entry $quiz): array
    {
        $rows = $quiz->value('questions');
        if (! is_array($rows)) {
            return [];
        }

        $questions = [];
        foreach (array_values($rows) as $index => $row) {
            if (! is_array($row) || ($row['enabled'] ?? true) === false) {
                continue;
            }

            $id = $row[RowId::handle()] ?? null;
            $handle = is_string($id) && $id !== '' ? $id : 'question_'.($index + 1);
            $questions[$handle] = $row;
        }

        return $questions;
    }

    /**
     * A `quiz` field's configuration for one choice question.
     *
     * Toggles pass through as stored, so the scorer judges them by its own rule.
     * The explanation is always switched on; a blank one is passed as none.
     *
     * @param  array<mixed>  $question  The question's stored values.
     * @return array<string, mixed> The field configuration.
     */
    public static function choiceField(array $question): array
    {
        $explanation = $question['answer_explanation'] ?? null;
        $hasExplanation = is_string($explanation) && trim($explanation) !== '';

        return [
            'type' => 'quiz',
            'display' => $question['question'] ?? null,
            'question_fieldtype' => $question['question_fieldtype'] ?? 'radio',
            'weighted_score_query' => $question['weighted_score_query'] ?? false,
            'options' => $question['options'] ?? [],
            'answer_explanation_query' => true,
            'answer_explanation' => $hasExplanation ? $explanation : null,
        ];
    }

    /**
     * A form, never saved, that holds a blueprint and a quiz's scoring settings.
     *
     * @param  StatamicBlueprint  $blueprint  The quiz fields.
     * @param  Entry  $quiz  The quiz entry, whose pass mark and grades the scorer reads.
     * @return Form The form.
     */
    private static function form(StatamicBlueprint $blueprint, Entry $quiz): Form
    {
        // The property name is the add-on's own, so it cannot collide with one a Statamic release adds to `Form`
        // (6.45 added `$fields`, and redeclaring that one is a fatal error)
        $form = new class($blueprint) extends Form
        {
            public function __construct(private readonly StatamicBlueprint $aetherLmsQuizFields)
            {
                parent::__construct();
            }

            public function blueprint(): StatamicBlueprint
            {
                return $this->aetherLmsQuizFields;
            }
        };
        $form->set('quiz_pass_percent', $quiz->value('pass_percent'));
        $form->set('quiz_grades', $quiz->value('grades'));

        return $form;
    }
}
