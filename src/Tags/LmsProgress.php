<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Tags;

use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\User;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Lms\Enrollment\EnrollmentGuard;
use UAMSWeb\Aether\Lms\Progress\Progress;
use UAMSWeb\Aether\Lms\Structure\CourseOutline;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * `{{ lms_progress }}`: how much of a course the signed-in user has completed.
 *
 * It takes the course from its `course` parameter, or from the page it is on: a
 * course, or a lesson or topic of one. Alone it renders the percentage of the
 * course's lessons completed, as a whole number; as a pair it gives `percent`,
 * `completed` and `total`. A visitor has completed nothing. It renders nothing
 * unless progress is on and the course is live. A page that renders it is sent
 * uncacheable, since what it shows depends on who asks.
 */
final class LmsProgress extends Tags
{
    /**
     * The tag's handle.
     *
     * @var string
     */
    protected static $handle = 'lms_progress';

    /**
     * Render the user's progress through the course.
     *
     * @return string The percentage, the pair's markup, or an empty string when there is no course.
     */
    public function index(): string
    {
        // Find the course the tag names, or the page's course
        $id = $this->params->get('course') ?? $this->context->get('id');
        $found = is_scalar($id) || $id instanceof \Stringable ? Entries::find((string) $id) : null;
        $progress = app(Progress::class);
        $course = Progress::enabled() ? (CourseOutline::live($found, Structure::COURSES) ?? $progress->step($found)['course'] ?? null) : null;
        if (! $course instanceof Entry) {
            return '';
        }

        // Keep the page out of every cache: what it shows depends on who asks
        request()->attributes->set(EnrollmentGuard::PER_USER, true);

        // Complete an enrollment the course's lessons no longer hold open, then give the pair every count, and the single tag the whole percentage
        $user = User::current();
        $progress->settle($user, $course);
        $values = $progress->of($user, $course);
        if ($this->isPair) {
            return "{$this->parse($values)}";
        }

        return (string) (int) floor($values['percent']);
    }
}
