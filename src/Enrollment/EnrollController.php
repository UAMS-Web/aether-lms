<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Enrollment;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\User;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use UAMSWeb\Aether\Lms\Features;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;
use UAMSWeb\Aether\Lms\Structure\CourseOutline;
use UAMSWeb\Aether\Lms\Structure\Structure;
use UAMSWeb\Aether\Lms\Views\PageView;

/**
 * Enrolls the signed-in user in a course: `POST /!/aether-lms/enroll/{course}`.
 *
 * The route sits in the `web` middleware group, so a request without the
 * session's CSRF token is refused, and it is rate limited by
 * {@see EnrollController::RATE_LIMITER}. A visitor is sent to sign in, a closed
 * course refuses with the explanation page, an open course needs no enrollment,
 * and a free course enrolls the user once, however often it is asked.
 */
final readonly class EnrollController
{
    /**
     * The rate limiter the route uses.
     */
    public const string RATE_LIMITER = 'aether-lms.enroll';

    /**
     * @param  CourseAccess  $access  Decides who may enroll.
     * @param  EnrollmentState  $state  Builds the explanation page's values.
     * @param  LearnerRecords  $records  Records the enrollment.
     */
    public function __construct(
        private CourseAccess $access,
        private EnrollmentState $state,
        private LearnerRecords $records,
    ) {}

    /**
     * Enroll the signed-in user in a course.
     *
     * @param  string  $course  The course entry id.
     * @return RedirectResponse|Response A redirect to the course or to sign in, or the explanation page for a closed course.
     *
     * @throws NotFoundHttpException When enrollment is switched off, or the id names no live course.
     */
    public function __invoke(string $course): RedirectResponse|Response
    {
        // Answer as though the route did not exist when the feature is off or the course is not live
        $entry = CourseOutline::live(Entries::find($course), Structure::COURSES);
        if (! Features::enabled(Features::ENROLLMENT) || ! $entry instanceof Entry) {
            throw new NotFoundHttpException;
        }

        // Send a visitor to sign in, asking to come back to the course
        $user = User::current();
        if ($user === null) {
            return redirect(EnrollmentState::loginUrl(CourseAccess::url($entry)));
        }

        // Refuse a course that does not take self-enrollment, unless it needs none
        $mode = $this->access->mode($entry);
        if ($mode === 'closed') {
            return PageView::notEnrolled($this->state->for($entry, $user));
        }

        // Enroll in a free course; an open course needs no enrollment
        if ($mode === 'free') {
            $this->records->enroll(CourseAccess::userId($user), CourseAccess::entryId(CourseAccess::origin($entry)));
        }

        return redirect(CourseAccess::url($entry) ?? '/');
    }
}
