<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Tags;

use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\User;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Lms\Blocks\CourseBlocks;
use UAMSWeb\Aether\Lms\Enrollment\CourseAccess;
use UAMSWeb\Aether\Lms\Enrollment\EnrollmentGuard;
use UAMSWeb\Aether\Lms\Progress\Progress;
use UAMSWeb\Aether\Lms\Structure\CourseOutline;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * `{{ lms_course_progress course="<id>" }}...{{ /lms_course_progress }}`: the signed-in
 * user's progress in one course, for the course progress block.
 *
 * A pair, drawn once, that gives `course_id`, `course_title`, `course_url`, `percent`,
 * `completed` and `total`. It draws nothing for a visitor, while the blocks or progress
 * are off, or when the course is not live. A page that renders it for a live course is
 * sent uncacheable, a visitor's page included, since what it shows depends on who asks.
 * A course counts as live only when it is published in its site and where it was written.
 */
final class LmsCourseProgress extends Tags
{
    /**
     * The tag's handle.
     *
     * @var string
     */
    protected static $handle = 'lms_course_progress';

    /**
     * Render the pair once with the user's progress in the course.
     *
     * @return string The pair's markup, or an empty string.
     */
    public function index(): string
    {
        // Find the live course the tag names, while the blocks and progress are on
        $found = self::find($this->params->get('course'));
        $course = CourseBlocks::enabled() && Progress::enabled() ? CourseOutline::live($found, Structure::COURSES) : null;
        if (! $course instanceof Entry || ! CourseOutline::live(CourseAccess::origin($course), Structure::COURSES) instanceof Entry) {
            return '';
        }

        // Keep the page out of every cache: a visitor's page must not be served to a learner
        request()->attributes->set(EnrollmentGuard::PER_USER, true);

        // Draw nothing for a visitor
        $user = User::current();
        if ($user === null) {
            return '';
        }

        // Complete an enrollment the course's lessons no longer hold open, then give the counts
        $progress = app(Progress::class);
        $progress->settle($user, $course);

        $values = $progress->of($user, $course);

        return "{$this->parse([
            'course_id' => CourseAccess::entryId($course),
            'course_title' => $course->value('title'),
            'course_url' => CourseAccess::url($course),
            ...$values,
        ])}";
    }

    /**
     * The entry a `course` parameter names.
     *
     * An entries field limited to one item reaches the tag as the entry, or as a query
     * when the site augments every entries field to a query, and a template may pass an
     * id or a list; a query or a list gives its first entry.
     *
     * @param  mixed  $course  The parameter's value.
     * @return mixed The entry found, or null.
     */
    private static function find(mixed $course): mixed
    {
        return match (true) {
            $course instanceof Entry => $course,
            is_object($course) && method_exists($course, 'first') => $course->first(),
            is_string($course) => Entries::find($course),
            default => null,
        };
    }
}
