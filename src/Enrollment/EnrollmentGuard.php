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
use UAMSWeb\Aether\Lms\Structure\CourseOutline;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * Refuses a lesson or topic page to a user who may not view its course, before
 * the page renders, with the explanation page in its place.
 *
 * The add-on pushes it onto Statamic's `statamic.web` middleware group, so it
 * runs for every front-end entry request, in a structured collection as in any
 * other. A lesson or topic of a course that is not open is marked uncacheable
 * whether it is shown or refused, and so is the course page, whose enroll
 * control differs from user to user, so the static cache never stores one
 * user's page for another. A lesson or topic whose lesson or course is missing
 * or not live is not found, and so is a draft lesson or topic of such a course
 * to anyone but staff: nothing then says who may see it.
 *
 * Only the entry's own page passes through here. Content printed elsewhere (a
 * `collection` or `nav` tag on another page, the REST and GraphQL APIs, search
 * results) is not guarded; the README lists them.
 */
final readonly class EnrollmentGuard
{
    /**
     * The header Statamic's static cache reads as "do not cache this response".
     */
    public const string UNCACHEABLE = 'X-Statamic-Uncacheable';

    /**
     * The request attribute a tag sets when it draws a page for one user, so the
     * response is kept out of every cache whatever page it is on.
     */
    public const string PER_USER = 'aether-lms.per-user';

    /**
     * @param  CourseAccess  $access  Decides who may view a course.
     * @param  EnrollmentState  $state  Builds the explanation page's values.
     */
    public function __construct(
        private CourseAccess $access,
        private EnrollmentState $state,
    ) {}

    /**
     * Let the request through, or answer with the explanation page, and mark
     * uncacheable any page a tag drew for one user ({@see self::PER_USER}).
     *
     * @param  Request  $request  The front-end request.
     * @param  Closure(Request): Response  $next  The rest of the stack.
     * @return Response The page, or the explanation page.
     *
     * @throws NotFoundHttpException When the lesson or topic belongs to no live course.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Keep a page a tag drew for one user out of every cache, whichever path served it
        $response = $this->guard($request, $next);

        return $request->attributes->get(self::PER_USER) === true ? self::private($response) : $response;
    }

    /**
     * Serve or refuse a course, lesson or topic, and pass every other page through.
     *
     * @param  Request  $request  The front-end request.
     * @param  Closure(Request): Response  $next  The rest of the pipeline.
     * @return Response The page, or the explanation page.
     *
     * @throws NotFoundHttpException When a lesson or topic has no live course, or a non-staff user asks for a draft one.
     */
    private function guard(Request $request, Closure $next): Response
    {
        // Leave everything but a course, lesson or topic alone, and everything when the feature is off
        $entry = Features::enabled(Features::ENROLLMENT) ? CourseAccess::entryOf(Data::findByRequestUrl($request->url())) : null;
        $collection = $entry?->collectionHandle();
        if (! $entry instanceof Entry || ! in_array($collection, [Structure::COURSES, Structure::LESSONS, Structure::TOPICS], true)) {
            return $next($request);
        }

        // Refuse a lesson or topic no live course claims
        $course = $collection === Structure::COURSES ? CourseAccess::origin($entry) : $this->access->courseFor($entry);
        if (! $course instanceof Entry) {
            throw new NotFoundHttpException;
        }

        // Serve an open course and its content as any other page
        if ($this->access->mode($course) === 'open') {
            return $next($request);
        }

        // Serve the course page to anyone, as its enroll control is drawn for each user
        $user = User::current();
        if ($collection === Structure::COURSES) {
            return self::private($next($request));
        }

        // Keep a draft lesson or topic from naming its course to anyone but staff
        $staff = $this->access->isStaff($user);
        if (! $staff && ! CourseOutline::live($entry, (string) $collection) instanceof Entry) {
            throw new NotFoundHttpException;
        }

        // Show the content to staff and enrolled users, and the explanation to everyone else
        return self::private($this->access->canView($user, $course)
            ? $next($request)
            : response()->view('aether-lms::not-enrolled', $this->state->for($course, $user) + ['page_title' => self::title($entry)], 403));
    }

    /**
     * Keep a response out of every shared cache.
     *
     * @param  Response  $response  A response drawn for one user.
     * @return Response The response, marked uncacheable for Statamic's static cache and private for any other.
     */
    private static function private(Response $response): Response
    {
        $response->headers->set(self::UNCACHEABLE, 'true');
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    /**
     * An entry's title, for the explanation page.
     *
     * @param  Entry  $entry  A lesson or topic.
     * @return string Its title, or its id when it has none.
     */
    private static function title(Entry $entry): string
    {
        $title = $entry->value('title');

        return is_string($title) && $title !== '' ? $title : CourseAccess::entryId($entry);
    }
}
