<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Quizzes;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Statamic\Entries\Entry;
use Statamic\Facades\User;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use UAMSWeb\Aether\Forms\Settings\Scoring\Quiz\QuizQuestionResult;
use UAMSWeb\Aether\Lms\Certificates\CertificateDocument;
use UAMSWeb\Aether\Lms\Enrollment\CourseAccess;
use UAMSWeb\Aether\Lms\Enrollment\EnrollmentState;
use UAMSWeb\Aether\Lms\Tags\LmsQuiz;
use UAMSWeb\Aether\Lms\Views\PageView;

/**
 * Scores the signed-in user's answers to a quiz and records the attempt:
 * `POST /!/aether-lms/quiz/{quiz}`.
 *
 * The route sits in the `web` middleware group, so a request without the
 * session's CSRF token is refused, and it is rate limited by
 * {@see QuizController::RATE_LIMITER}. A visitor is sent to sign in, and a user
 * who may not view the quiz's course is refused with the explanation page. A
 * user at the attempt limit, and a user whose attempt was recorded, go back to
 * the page they submitted from, where `{{ lms_quiz }}` shows why or the result.
 */
final readonly class QuizController
{
    /**
     * The rate limiter the route uses.
     */
    public const string RATE_LIMITER = 'aether-lms.quiz';

    /**
     * The route's name, as Statamic registers the add-on's action routes.
     */
    public const string ROUTE = 'statamic.aether-lms.quiz';

    /**
     * The longest free-text answer kept, in characters.
     */
    public const int MAX_TEXT = 10000;

    /**
     * The longest choice answer accepted: an answer label, in characters.
     */
    public const int MAX_LABEL = 1000;

    /**
     * The most answers a checkbox question accepts.
     */
    public const int MAX_CHOICES = 100;

    /**
     * @param  QuizTaking  $taking  Decides who may submit, and scores and records the attempt.
     * @param  EnrollmentState  $state  Builds the explanation page's values.
     */
    public function __construct(
        private QuizTaking $taking,
        private EnrollmentState $state,
    ) {}

    /**
     * The session key a quiz's last result is flashed under.
     *
     * @param  string  $quizId  The quiz entry id.
     * @return string The key.
     */
    public static function resultKey(string $quizId): string
    {
        return 'aether-lms.quiz-result.'.$quizId;
    }

    /**
     * The submitted answers to a quiz's questions, checked against the shape each takes.
     *
     * A choice question takes an answer label, or a list of them for checkboxes,
     * and a free-text question a string of at most {@see self::MAX_TEXT}
     * characters; anything else sends the learner back with the errors, which
     * `{{ lms_quiz }}` shows beside each question, and uses no attempt.
     *
     * @param  Request  $request  The submission.
     * @param  Entry  $quiz  The quiz entry.
     * @param  string  $back  The page to send the learner back to.
     * @return array<string, mixed> The answers, keyed by question; an unanswered question is null.
     *
     * @throws ValidationException When an answer has the wrong shape or is too long.
     */
    private function answers(Request $request, Entry $quiz, string $back): array
    {
        // Name the shape each question's answer takes, and the question an error names
        $questions = QuizScoring::questions($quiz);
        $input = $request->only(array_keys($questions));
        $rules = [];
        $names = [];
        foreach ($questions as $handle => $question) {
            $names[$handle] = is_string($question['question'] ?? null) && $question['question'] !== '' ? '"'.$question['question'].'"' : $handle;
            if (($question['type'] ?? null) === 'free_text') {
                $rules[$handle] = ['nullable', 'string', 'max:'.self::MAX_TEXT];
            } elseif (($question['question_fieldtype'] ?? 'radio') === 'checkboxes') {
                // Statamic's checkbox view sends a blank entry ahead of the boxes ticked, so an empty list still arrives
                if (is_array($input[$handle] ?? null)) {
                    $input[$handle] = array_values(array_filter($input[$handle], static fn (mixed $value): bool => $value !== null && $value !== ''));
                }

                $rules[$handle] = ['nullable', 'array', 'max:'.self::MAX_CHOICES];
                $rules[$handle.'.*'] = ['string', 'max:'.self::MAX_LABEL];
                $names[$handle.'.*'] = $names[$handle];
            } else {
                $rules[$handle] = ['nullable', 'string', 'max:'.self::MAX_LABEL];
            }
        }

        // Check the submission, returning the learner to the quiz with the errors
        try {
            $valid = Validator::make($input, $rules, [], $names)->validateWithBag(LmsQuiz::ERROR_BAG);
        } catch (ValidationException $validationException) {
            throw $validationException->redirectTo($back);
        }

        $answers = [];
        foreach (array_keys($questions) as $handle) {
            $answers[$handle] = $valid[$handle] ?? null;
        }

        return $answers;
    }

    /**
     * The page a submission came from, as a path on this site.
     *
     * @param  Request  $request  The submission.
     * @return ?string The path and query, or null when the previous page is unknown or on another host.
     */
    public static function backPath(Request $request): ?string
    {
        $previous = parse_url(url()->previous());
        if (! is_array($previous) || (isset($previous['host']) && $previous['host'] !== $request->getHost())) {
            return null;
        }

        $path = $previous['path'] ?? '/';
        $path = str_starts_with($path, '/') && ! str_starts_with($path, '//') ? $path : '/';

        return isset($previous['query']) ? $path.'?'.$previous['query'] : $path;
    }

    /**
     * Score and record the signed-in user's answers.
     *
     * @param  Request  $request  The submission.
     * @param  string  $quiz  The quiz entry id.
     * @return RedirectResponse|Response A redirect back or to sign in, or the explanation page.
     *
     * @throws NotFoundHttpException When quizzes are switched off, or the id names no live quiz with a live course.
     */
    public function __invoke(Request $request, string $quiz): RedirectResponse|Response
    {
        // Answer as though the route did not exist when quizzes are off, or the quiz or its course is not live
        $entry = QuizTaking::quiz($quiz);
        $course = $entry instanceof Entry ? $this->taking->courseOf($entry) : null;
        if (! $entry instanceof Entry || ! $course instanceof Entry) {
            throw new NotFoundHttpException;
        }

        // Send a visitor to sign in, asking to come back to the page they submitted from
        $back = self::backPath($request) ?? CourseAccess::url($course) ?? '/';
        // Name the site of the page the form was sent from, for a certificate this completion issues
        CertificateDocument::completingFrom(url()->previous());

        $user = User::current();
        if ($user === null) {
            return redirect(EnrollmentState::loginUrl($back));
        }

        // Take only the answers to the quiz's own questions, each in the shape its question takes
        $answers = $this->answers($request, $entry, $back);

        // Refuse a user who may not view the course; one at the limit goes back to see why
        $outcome = $this->taking->submit($entry, $user, $answers);
        if ($outcome['refusal'] === QuizTaking::NOT_ENROLLED) {
            return PageView::notEnrolled($this->state->for($course, $user));
        }

        // Flash the result, or the refusal, for the quiz tag to show
        $score = $outcome['score'];
        $result = $score instanceof QuizScore ? [
            'status' => $score->status(),
            'percent' => round($score->percent, 2),
            'grade' => $score->grade,
            'questions' => array_map(static fn (QuizQuestionResult $question): array => [
                'question' => $question->label,
                'correct' => $question->isCorrect,
                'explanation' => $question->explanation,
            ], $score->results->questions),
        ] : ['status' => 'refused', 'refusal' => $outcome['refusal']];

        return redirect($back)->with(self::resultKey(QuizTaking::id($entry)), $result);
    }
}
