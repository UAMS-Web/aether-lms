<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Progress;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\User;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use UAMSWeb\Aether\Lms\Certificates\CertificateDocument;
use UAMSWeb\Aether\Lms\Enrollment\CourseAccess;
use UAMSWeb\Aether\Lms\Enrollment\EnrollmentState;
use UAMSWeb\Aether\Lms\Quizzes\QuizController;
use UAMSWeb\Aether\Lms\Views\PageView;

/**
 * Marks a lesson or topic complete for the signed-in user, from the form
 * `{{ lms_complete }}` draws.
 *
 * Only a user who may view the course may complete its content, and only once
 * linear progression has opened it to them. A lesson or topic that owns a live
 * quiz is refused: passing its quizzes completes it ({@see CompleteOnPassedQuiz}).
 * The user is sent back to the page they came from, with the refusal flashed as
 * `refusal` for a pair `{{ lms_complete }}`; the add-on's own view states the
 * same reason from the entry itself.
 */
final readonly class CompleteController
{
    /**
     * The rate limiter the route uses.
     */
    public const string RATE_LIMITER = 'aether-lms.complete';

    /**
     * The route's name.
     */
    public const string ROUTE = 'statamic.aether-lms.complete';

    /**
     * Why a lesson or topic was not completed: linear progression still locks it.
     */
    public const string LOCKED = 'locked';

    /**
     * Why a lesson or topic was not completed: it is completed by passing its quizzes.
     */
    public const string HAS_QUIZ = 'has-quiz';

    /**
     * @param  CourseAccess  $access  Decides who may view a course.
     * @param  EnrollmentState  $state  Builds the explanation page's values.
     * @param  Progress  $progress  Decides what is locked, and records completion.
     */
    public function __construct(
        private CourseAccess $access,
        private EnrollmentState $state,
        private Progress $progress,
    ) {}

    /**
     * The session key the refusal for a lesson or topic is flashed under.
     *
     * @param  string  $entryId  The lesson or topic entry id.
     * @return string The key.
     */
    public static function refusalKey(string $entryId): string
    {
        return 'aether-lms.complete-refusal.'.$entryId;
    }

    /**
     * Mark a lesson or topic complete for the signed-in user.
     *
     * @param  Request  $request  The submission.
     * @param  string  $entry  The lesson or topic entry id.
     * @return RedirectResponse|Response A redirect back or to sign in, or the explanation page for a user who may not view the course.
     *
     * @throws NotFoundHttpException When progress is off, or the id names no live lesson or topic of a live course.
     */
    public function __invoke(Request $request, string $entry): RedirectResponse|Response
    {
        // Answer as though the route did not exist unless the entry is a live lesson or topic of a live course
        $step = $this->progress->step(Entries::find($entry));
        if ($step === null) {
            throw new NotFoundHttpException;
        }

        ['entry' => $target, 'course' => $course] = $step;
        $back = QuizController::backPath($request) ?? CourseAccess::url($target) ?? '/';

        // Send a visitor to sign in, asking to come back
        // Name the site of the page the form was sent from, for a certificate this completion issues
        CertificateDocument::completingFrom(url()->previous());

        $user = User::current();
        if ($user === null) {
            return redirect(EnrollmentState::loginUrl($back));
        }

        // Refuse a user who may not view the course
        if (! $this->access->canView($user, $course)) {
            return PageView::notEnrolled($this->state->for($course, $user));
        }

        // Refuse what linear progression still locks, and what passing a quiz completes
        $id = CourseAccess::entryId($target);
        $refusal = match (true) {
            $this->progress->blocker($user, $target, $course) instanceof Entry => self::LOCKED,
            $this->progress->quizzes($target) !== [] => self::HAS_QUIZ,
            default => null,
        };
        if ($refusal !== null) {
            return redirect($back)->with(self::refusalKey($id), $refusal);
        }

        // Record it, and a group member's enrollment the course's completion needs, completing the course with its last lesson
        $this->access->recordGroupEnrollment($user, $course);
        $this->progress->complete(CourseAccess::userId($user), $target, $course);

        return redirect($back);
    }
}
