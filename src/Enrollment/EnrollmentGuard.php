<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Enrollment;

use Closure;
use Illuminate\Http\Request;
use Statamic\Entries\Entry;
use Statamic\Facades\Data;
use Statamic\Facades\User;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use UAMSWeb\Aether\Lms\Features;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * Refuses a lesson or topic page to a user who may not view its course, before
 * the page renders, with the explanation page in its place.
 *
 * The add-on pushes it onto Statamic's `statamic.web` middleware group, so it
 * runs for every front-end entry request. A lesson or topic of a course that
 * is not open is marked uncacheable whether it is shown or refused, so the
 * static cache never stores one learner's page for another. A lesson or topic
 * whose lesson or course is missing or not live is not found: nothing says
 * who may see it.
 */
final readonly class EnrollmentGuard
{
    /**
     * The header Statamic's static cache reads as "do not cache this response".
     */
    public const string UNCACHEABLE = 'X-Statamic-Uncacheable';

    /**
     * @param  CourseAccess  $access  Decides who may view a course.
     * @param  EnrollmentState  $state  Builds the explanation page's values.
     */
    public function __construct(
        private CourseAccess $access,
        private EnrollmentState $state,
    ) {}

    /**
     * Let the request through, or answer with the explanation page.
     *
     * @param  Request  $request  The front-end request.
     * @param  Closure(Request): Response  $next  The rest of the stack.
     * @return Response The page, or the explanation page.
     *
     * @throws NotFoundHttpException When the lesson or topic belongs to no live course.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Leave everything but a lesson or topic alone, and everything when the feature is off
        $entry = Features::enabled(Features::ENROLLMENT) ? Data::findByRequestUrl($request->url()) : null;
        if (! $entry instanceof Entry || ! in_array($entry->collectionHandle(), [Structure::LESSONS, Structure::TOPICS], true)) {
            return $next($request);
        }

        // Refuse a lesson or topic no live course claims
        $course = $this->access->courseFor($entry);
        if (! $course instanceof Entry) {
            throw new NotFoundHttpException;
        }

        // Serve an open course's content as any other page
        if ($this->access->mode($course) === 'open') {
            return $next($request);
        }

        // Show the content to staff and enrolled users, and the explanation to everyone else, neither cached
        $user = User::current();
        $response = $this->access->canView($user, $course)
            ? $next($request)
            : response()->view('aether-lms::not-enrolled', $this->state->for($course, $user), 403);
        $response->headers->set(self::UNCACHEABLE, 'true');
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
