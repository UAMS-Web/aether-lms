<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Tags;

use Statamic\Entries\Entry;
use Statamic\Facades\User;
use Statamic\Fields\Field;
use Statamic\Forms\RenderableField;
use Statamic\Tags\Concerns\RendersForms;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Lms\Enrollment\CourseAccess;
use UAMSWeb\Aether\Lms\Enrollment\EnrollmentGuard;
use UAMSWeb\Aether\Lms\Enrollment\EnrollmentState;
use UAMSWeb\Aether\Lms\Quizzes\QuizController;
use UAMSWeb\Aether\Lms\Quizzes\QuizScoring;
use UAMSWeb\Aether\Lms\Quizzes\QuizTaking;

/**
 * `{{ lms_quiz quiz="<id>" }}`: a quiz a learner answers, or the result of
 * their last submission.
 *
 * It renders the add-on's `quiz` view. A choice question is rendered as a
 * `quiz` field through aether-form-settings' own field view, the one a quiz form
 * uses, so only the answer labels reach the page; a free-text question is
 * rendered as a textarea field the same way. Those views draw only the inputs,
 * so the `quiz` view prints each question's text and error itself, as a form
 * template does. In place of the form, a visitor
 * sees a sign-in link, a user who may not view the quiz's course sees why, and
 * a user at the attempt limit sees that they have no attempts left. It renders
 * nothing when quizzes are switched off or the id names no live quiz with a
 * live course.
 *
 * A page that renders it is sent uncacheable, as the guard marks it, so Statamic's
 * static cache never serves one learner's result or standing to another.
 */
final class LmsQuiz extends Tags
{
    use RendersForms;

    /**
     * The tag's handle.
     *
     * @var string
     */
    protected static $handle = 'lms_quiz';

    /**
     * The error bag a rejected submission's errors are kept in, which each question's field shows.
     */
    public const string ERROR_BAG = 'aether-lms-quiz';

    /**
     * Render the quiz.
     *
     * @return string The quiz, or an empty string.
     */
    public function index(): string
    {
        // Find the quiz the tag names, and its course
        $quiz = QuizTaking::quiz($this->params->get('quiz'));
        $taking = app(QuizTaking::class);
        $course = $quiz instanceof Entry ? $taking->courseOf($quiz) : null;
        if (! $quiz instanceof Entry || ! $course instanceof Entry) {
            return '';
        }

        // Keep the page out of every cache: what it shows depends on who asks, and on their last result
        request()->attributes->set(EnrollmentGuard::PER_USER, true);

        // Gather where the user stands, the result of a submission just made, and the questions to answer
        $user = User::current();
        $id = QuizTaking::id($quiz);
        $result = session(QuizController::resultKey($id));
        $values = [
            'quiz_id' => $id,
            'quiz_title' => is_string($title = $quiz->get('title')) ? $title : $id,
            'submit_url' => route(QuizController::ROUTE, ['quiz' => $id]),
            'result' => is_array($result) ? $result : null,
            'questions' => $this->questions($quiz),
            ...$taking->standing($quiz, $user),
            ...app(EnrollmentState::class)->for($course, $user),
            'login_url' => EnrollmentState::loginUrl(request()->getRequestUri()),
            'can_enroll' => $user !== null && app(CourseAccess::class)->canSelfEnroll($user, $course),
        ];

        // Render the add-on's view, or the site's copy of it
        $content = response()->view('aether-lms::quiz', $values)->getContent();

        return is_string($content) ? $content : '';
    }

    /**
     * Each question, rendered as a form field.
     *
     * @param  Entry  $quiz  The quiz entry.
     * @return list<array{handle: string, id: string, question: string, type: string, error: ?string, field: string}> The questions in order, each with the error a rejected submission left on it.
     */
    private function questions(Entry $quiz): array
    {
        $questions = [];
        foreach (QuizScoring::questions($quiz) as $handle => $question) {
            $type = $question['type'] ?? null;
            $text = is_string($question['question'] ?? null) ? $question['question'] : '';
            $config = match ($type) {
                'choice' => QuizScoring::choiceField($question),
                'free_text' => ['type' => 'textarea', 'display' => $text],
                default => null,
            };
            if ($config === null) {
                continue;
            }

            // Give the field an id carrying the quiz, so two quizzes on one page never share one
            $field = new Field($handle, $config);
            $id = self::fieldId($quiz, $handle);
            $data = $this->getRenderableField($field, self::ERROR_BAG, fn (array $data): array => ['id' => $id] + $data);
            $renderable = $data['field'] ?? null;
            $questions[] = [
                'handle' => $handle,
                'id' => $id,
                'question' => $text,
                'type' => (string) $type,
                'error' => is_string($data['error'] ?? null) ? $data['error'] : null,
                'field' => $renderable instanceof RenderableField ? $renderable->toHtml() : '',
            ];
        }

        return $questions;
    }

    /**
     * A question's field id, unique to its quiz on a page.
     *
     * Statamic builds a field's id from the form name and the field's handle,
     * and every quiz shares one form name, so two quizzes whose questions share
     * a handle would share ids. The quiz id is added, and each run of characters
     * other than letters and digits becomes one hyphen.
     *
     * @param  Entry  $quiz  The quiz entry.
     * @param  string  $handle  The question's handle.
     * @return string The id, such as `aether-lms-quiz-check-in-question-1-field`.
     */
    public static function fieldId(Entry $quiz, string $handle): string
    {
        $raw = 'aether-lms-quiz-'.QuizTaking::id($quiz).'-'.$handle.'-field';

        return (string) preg_replace('/[^A-Za-z0-9]+/', '-', $raw);
    }
}
