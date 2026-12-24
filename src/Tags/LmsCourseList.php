<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Tags;

use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\Site;
use Statamic\Facades\User;
use Statamic\Sites\Site as SiteObject;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Lms\Blocks\CourseBlocks;
use UAMSWeb\Aether\Lms\Enrollment\CourseAccess;
use UAMSWeb\Aether\Lms\Enrollment\EnrollmentGuard;
use UAMSWeb\Aether\Lms\Structure\CourseOutline;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * `{{ lms_course_list }}...{{ /lms_course_list }}`: the courses the course list block shows.
 *
 * A pair, drawn once, that gives `courses` and `total`. Each course gives `id`,
 * `title`, `url`, `summary`, `access_mode`, `enrolled` and `action`: `continue` for a
 * user enrolled in it, `enroll` for a `free` course they are not enrolled in, and
 * `view` otherwise. It lists the current site's published courses by title, and
 * takes `access_mode` (one mode, several separated by `|`, or a list) and `limit`.
 * It draws nothing while the blocks are off or no course matches. A page that lists
 * a `free` or `closed` course is sent uncacheable, since its links depend on who asks.
 */
final class LmsCourseList extends Tags
{
    /**
     * The tag's handle.
     *
     * @var string
     */
    protected static $handle = 'lms_course_list';

    /**
     * The access modes a course can have.
     */
    private const array MODES = ['open', 'free', 'closed'];

    /**
     * Render the pair once with the matching courses.
     *
     * @return string The pair's markup, or an empty string.
     */
    public function index(): string
    {
        // Draw nothing while the blocks are off
        if (! CourseBlocks::enabled()) {
            return '';
        }

        // Gather the current site's published courses in the modes asked for, up to the limit
        $modes = $this->modes();
        $limit = $this->params->int('limit', 0);
        $access = app(CourseAccess::class);
        $user = User::current();
        $courses = [];
        $perUser = false;
        foreach (self::liveCourses() as $course) {
            $mode = $access->mode($course);
            if ($modes !== [] && ! in_array($mode, $modes, true)) {
                continue;
            }

            $enrolled = $access->isEnrolled($user, $course);
            $perUser = $perUser || $mode !== 'open';
            $courses[] = [
                'id' => CourseAccess::entryId($course),
                'title' => $course->get('title'),
                'url' => CourseAccess::url($course),
                'summary' => $course->get('summary'),
                'access_mode' => $mode,
                'enrolled' => $enrolled,
                'action' => match (true) {
                    $enrolled => 'continue',
                    $mode === 'free' => 'enroll',
                    default => 'view',
                },
            ];
            if ($limit > 0 && count($courses) >= $limit) {
                break;
            }
        }

        if ($courses === []) {
            return '';
        }

        // Keep the page out of every cache when a link depends on who asks
        if ($perUser) {
            request()->attributes->set(EnrollmentGuard::PER_USER, true);
        }

        return "{$this->parse(['courses' => $courses, 'total' => count($courses)])}";
    }

    /**
     * The current site's published courses, by title.
     *
     * @return list<Entry> The courses.
     */
    private static function liveCourses(): array
    {
        $current = Site::current();
        $site = $current instanceof SiteObject ? $current->handle() : null;
        $courses = [];
        foreach (Entries::whereCollection(Structure::COURSES)->all() as $entry) {
            $course = CourseOutline::live($entry, Structure::COURSES);
            if ($course instanceof Entry && $course->locale() === $site) {
                $courses[] = $course;
            }
        }

        usort($courses, fn (Entry $a, Entry $b): int => strnatcasecmp(self::title($a), self::title($b)));

        return $courses;
    }

    /**
     * A course's title, for sorting.
     *
     * @param  Entry  $course  A course.
     * @return string The title, or an empty string when it has none.
     */
    private static function title(Entry $course): string
    {
        $title = $course->get('title');

        return is_string($title) ? $title : '';
    }

    /**
     * The access modes the `access_mode` parameter asks for.
     *
     * @return list<string> The known modes it names, or none to take every mode.
     */
    private function modes(): array
    {
        $value = $this->params->get('access_mode');
        $names = is_array($value) ? $value : explode('|', is_string($value) ? $value : '');

        return array_values(array_intersect(self::MODES, array_map(fn (mixed $name): string => is_string($name) ? trim($name) : '', $names)));
    }
}
