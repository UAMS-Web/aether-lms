<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Tags;

use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\User;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Lms\Enrollment\CourseAccess;
use UAMSWeb\Aether\Lms\Enrollment\EnrollmentGuard;
use UAMSWeb\Aether\Lms\Features;
use UAMSWeb\Aether\Lms\Progress\Progress;
use UAMSWeb\Aether\Lms\Quizzes\Quizzes;
use UAMSWeb\Aether\Lms\Structure\CourseOutline;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * `{{ lms_outline }}...{{ /lms_outline }}` and `{{ lms_outline:nav }}...{{ /lms_outline:nav }}`:
 * a course's lessons with the user's completion marks, and the steps around a lesson or topic.
 *
 * `lms_outline` takes the course from its `course` parameter or the page it is
 * on (a course, or a lesson or topic of one) and gives `course_id`,
 * `course_title`, `course_url`, `lessons` and `quizzes`. Each lesson gives `id`, `title`,
 * `url`, `completed`, `locked`, `current` and `topics`, each topic `id`,
 * `title`, `url`, `completed` and `current`. Entries are shown as the page's
 * site has them. `quizzes` lists, as `quiz_id`, the live quizzes the course
 * owns, for `lms_quiz`. A page that renders it is sent uncacheable, since the
 * marks depend on who asks.
 *
 * `lms_outline:nav` takes the lesson or topic the page is (or the `entry`
 * parameter names) and gives `previous_title`, `previous_url`, `next_title`
 * and `next_url` (the neighboring lesson, or for a topic the neighboring topic
 * of its lesson), `up_title` and `up_url` (the course, or for a topic its
 * lesson), `course_title` and `course_url`, and `quizzes`, the live quizzes the
 * lesson or topic owns. It reads only the structure, so its page stays cacheable.
 *
 * Both render nothing while the course structure is off or nothing live is found.
 */
final class LmsOutline extends Tags
{
    /**
     * The tag's handle.
     *
     * @var string
     */
    protected static $handle = 'lms_outline';

    /**
     * Render the pair once with the course's lessons and the user's marks.
     *
     * @return string The pair's markup, or an empty string.
     */
    public function index(): string
    {
        // Find the live course the tag names or the page belongs to
        $page = self::entryFrom($this->params->get('course') ?? $this->context->get('id'));
        $course = $page instanceof Entry ? self::courseOf($page) : null;
        if (! $course instanceof Entry) {
            return '';
        }

        // Keep the page out of every cache: the marks depend on who asks
        request()->attributes->set(EnrollmentGuard::PER_USER, true);

        // Mark each lesson, and each of its topics, for the user, in the page's site
        $progress = app(Progress::class);
        $user = User::current();
        $currentId = CourseAccess::entryId(CourseAccess::origin($page));
        $lessons = [];
        foreach ($progress->lessons($course) as $lesson) {
            $shown = self::inSiteOf($lesson, $page, Structure::LESSONS);
            $topics = [];
            foreach (self::topicsOf($lesson) as $topic) {
                $topics[] = [
                    'id' => CourseAccess::entryId($topic),
                    'title' => self::inSiteOf($topic, $page, Structure::TOPICS)->value('title'),
                    'url' => CourseAccess::url(self::inSiteOf($topic, $page, Structure::TOPICS)),
                    'completed' => $progress->isComplete($user, $topic),
                    'current' => CourseAccess::entryId($topic) === $currentId,
                ];
            }

            $lessons[] = [
                'id' => CourseAccess::entryId($lesson),
                'title' => $shown->value('title'),
                'url' => CourseAccess::url($shown),
                'completed' => $progress->isComplete($user, $lesson),
                'locked' => $progress->blocker($user, $lesson, $course) instanceof Entry,
                'current' => CourseAccess::entryId($lesson) === $currentId,
                'topics' => $topics,
            ];
        }

        $shownCourse = self::inSiteOf($course, $page, Structure::COURSES);

        return "{$this->parse([
            'course_id' => CourseAccess::entryId($course),
            'course_title' => $shownCourse->value('title'),
            'course_url' => CourseAccess::url($shownCourse),
            'lessons' => $lessons,
            'quizzes' => self::quizzesOwnedBy($course),
        ])}";
    }

    /**
     * Render the pair once with the steps around a lesson or topic.
     *
     * @return string The pair's markup, or an empty string.
     */
    public function nav(): string
    {
        // Find the live lesson or topic, and its live course
        $page = self::entryFrom($this->params->get('entry') ?? $this->context->get('id'));
        $lesson = $page instanceof Entry ? CourseOutline::live($page, Structure::LESSONS) : null;
        $topic = $page instanceof Entry ? CourseOutline::live($page, Structure::TOPICS) : null;
        $course = $page instanceof Entry ? self::courseOf($page) : null;
        if (! $course instanceof Entry || (! $lesson instanceof Entry && ! $topic instanceof Entry)) {
            return '';
        }

        // Step between lessons, or between the topics of a lesson
        $outline = app(CourseOutline::class);
        if ($lesson instanceof Entry) {
            $previous = $outline->previousLesson($lesson);
            $next = $outline->nextLesson($lesson);
            $up = CourseAccess::inSite($course, $lesson);
        } else {
            [$previous, $next] = self::neighborTopics($topic);
            $up = $outline->lessonOf($topic);
        }

        $shownCourse = CourseAccess::inSite($course, $page);

        return "{$this->parse([
            'previous_title' => $previous?->value('title'),
            'previous_url' => $previous instanceof Entry ? CourseAccess::url($previous) : null,
            'next_title' => $next?->value('title'),
            'next_url' => $next instanceof Entry ? CourseAccess::url($next) : null,
            'up_title' => $up?->value('title'),
            'up_url' => $up instanceof Entry ? CourseAccess::url($up) : null,
            'course_title' => $shownCourse->value('title'),
            'course_url' => CourseAccess::url($shownCourse),
            'quizzes' => self::quizzesOwnedBy(CourseAccess::origin($page)),
        ])}";
    }

    /**
     * The entry a parameter or the page names.
     *
     * @param  mixed  $value  An entry, an entries field's value, or an id.
     * @return ?Entry The entry, or null.
     */
    private static function entryFrom(mixed $value): ?Entry
    {
        $found = match (true) {
            $value instanceof Entry => $value,
            is_object($value) && method_exists($value, 'first') => $value->first(),
            is_scalar($value) || $value instanceof \Stringable => Entries::find((string) $value),
            default => null,
        };

        return $found instanceof Entry ? $found : null;
    }

    /**
     * The live course, as written, an entry is or belongs to.
     *
     * @param  Entry  $entry  A course, lesson or topic.
     * @return ?Entry The course, or null while the structure is off or there is no live course.
     */
    private static function courseOf(Entry $entry): ?Entry
    {
        if (! Features::enabled(Features::STRUCTURE)) {
            return null;
        }

        $course = CourseOutline::live($entry, Structure::COURSES) ?? app(CourseAccess::class)->courseFor($entry);
        $origin = $course instanceof Entry ? CourseOutline::live(CourseAccess::origin($course), Structure::COURSES) : null;

        return $origin instanceof Entry ? $origin : null;
    }

    /**
     * The live topics a lesson lists, as written, in order.
     *
     * @param  Entry  $lesson  A lesson, as written.
     * @return list<Entry> The topics that name the lesson, each once.
     */
    private static function topicsOf(Entry $lesson): array
    {
        $topics = [];
        foreach (array_unique(CourseOutline::ids($lesson->value('topics'))) as $id) {
            $found = Entries::find($id);
            $topic = CourseOutline::live($found instanceof Entry ? CourseAccess::origin($found) : null, Structure::TOPICS);
            $owner = $topic instanceof Entry ? CourseOutline::ids($topic->value('lesson'))[0] ?? null : null;
            if ($topic instanceof Entry && $owner === $lesson->id()) {
                $topics[] = $topic;
            }
        }

        return $topics;
    }

    /**
     * The live quizzes an entry owns, in id order.
     *
     * @param  Entry  $owner  A course, lesson or topic, as written.
     * @return list<array{quiz_id: string}> Each quiz's id, empty while quizzes are off.
     */
    private static function quizzesOwnedBy(Entry $owner): array
    {
        if (! Quizzes::enabled()) {
            return [];
        }

        $quizzes = [];
        foreach (Entries::whereCollection(Quizzes::COLLECTION)->sortBy(static fn (mixed $quiz): string => $quiz instanceof Entry ? CourseAccess::entryId($quiz) : '') as $quiz) {
            // Take each quiz once, as written, whatever its localizations
            $live = $quiz instanceof Entry && ! $quiz->hasOrigin() ? CourseOutline::live($quiz, Quizzes::COLLECTION) : null;
            if ($live instanceof Entry && (CourseOutline::ids($live->value('owner'))[0] ?? null) === $owner->id()) {
                $quizzes[] = ['quiz_id' => CourseAccess::entryId($live)];
            }
        }

        return $quizzes;
    }

    /**
     * The topics either side of a topic in its lesson, in the topic's site.
     *
     * @param  Entry  $topic  A live topic, or a localization of one.
     * @return array{0: ?Entry, 1: ?Entry} The previous and next topics.
     */
    private static function neighborTopics(Entry $topic): array
    {
        $found = Entries::find(CourseOutline::ids(CourseAccess::origin($topic)->value('lesson'))[0] ?? '');
        $lesson = $found instanceof Entry ? CourseOutline::live(CourseAccess::origin($found), Structure::LESSONS) : null;
        $topics = $lesson instanceof Entry ? self::topicsOf($lesson) : [];
        $ids = array_map(CourseAccess::entryId(...), $topics);
        $position = array_search(CourseAccess::entryId(CourseAccess::origin($topic)), $ids, true);
        if ($position === false) {
            return [null, null];
        }

        $previous = $topics[$position - 1] ?? null;
        $next = $topics[$position + 1] ?? null;

        return [
            $previous instanceof Entry ? self::inSiteOf($previous, $topic, Structure::TOPICS) : null,
            $next instanceof Entry ? self::inSiteOf($next, $topic, Structure::TOPICS) : null,
        ];
    }

    /**
     * An entry's localization in another entry's site, where it is live there, or the entry as written.
     *
     * @param  Entry  $entry  An entry, as written.
     * @param  ?Entry  $holder  The entry whose site to look in, or null for none.
     * @param  string  $collection  The entry's collection.
     * @return Entry The entry to show.
     */
    private static function inSiteOf(Entry $entry, ?Entry $holder, string $collection): Entry
    {
        return $holder instanceof Entry ? CourseOutline::live(CourseAccess::inSite($entry, $holder), $collection) ?? $entry : $entry;
    }
}
