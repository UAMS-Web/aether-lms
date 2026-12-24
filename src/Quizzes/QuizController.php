<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Quizzes;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Statamic\Entries\Entry;
use Statamic\Facades\User;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use UAMSWeb\Aether\Forms\Settings\Scoring\Quiz\QuizQuestionResult;
use UAMSWeb\Aether\Lms\Enrollment\CourseAccess;
use UAMSWeb\Aether\Lms\Enrollment\EnrollmentState;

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
     * The page a submission came from, as a path on this site.
     *
     * @param  Request  $request  The submission.
     * @return ?string The path and query, or null when the previous page is unknown or on another host.
     */
    private static function backPath(Request $request): ?string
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
        $user = User::current();
        if ($user === null) {
            return redirect(EnrollmentState::loginUrl($back));
        }

        // Take only the answers to the quiz's own questions
        $answers = [];
        foreach (array_keys(QuizScoring::questions($entry)) as $handle) {
            $answers[$handle] = $request->input($handle);
        }

        // Refuse a user who may not view the course; one at the limit goes back to see why
        $outcome = $this->taking->submit($entry, $user, $answers);
        if ($outcome['refusal'] === QuizTaking::NOT_ENROLLED) {
            return response()->view('aether-lms::not-enrolled', $this->state->for($course, $user), 403);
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
