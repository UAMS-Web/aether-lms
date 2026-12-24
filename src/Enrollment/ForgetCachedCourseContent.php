<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Enrollment;

use Statamic\Entries\Entry;
use Statamic\Events\EntrySaved;
use Statamic\Facades\Entry as Entries;
use Statamic\StaticCaching\Cacher;
use UAMSWeb\Aether\Lms\Structure\CourseOutline;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * Removes a course's lesson and topic pages from Statamic's static cache when the
 * course is saved.
 *
 * A page cached while its course was open is served from the cache without
 * reaching {@see EnrollmentGuard}, so changing the course's access mode would
 * otherwise leave every cached lesson readable by anyone. Statamic already
 * removes the course's own page; this removes the pages beneath it, each
 * localization's included, since a localization inherits the reference.
 */
final readonly class ForgetCachedCourseContent
{
    /**
     * @param  Cacher  $cacher  The site's static cacher; the null cacher when caching is off.
     */
    public function __construct(private Cacher $cacher) {}

    /**
     * Forget the cached pages of a saved course's lessons and topics.
     *
     * @param  EntrySaved  $event  The save.
     */
    public function handle(EntrySaved $event): void
    {
        // Act only on a course
        $course = $event->entry;
        if (! $course instanceof Entry || $course->collectionHandle() !== Structure::COURSES) {
            return;
        }

        // Find the lessons that name the course, and the topics that name those lessons
        $lessons = self::naming(Structure::LESSONS, 'course', [CourseAccess::entryId(CourseAccess::origin($course))]);
        $topics = self::naming(Structure::TOPICS, 'lesson', array_map(CourseAccess::entryId(...), $lessons));

        // Forget each page
        $urls = [];
        foreach ([...$lessons, ...$topics] as $entry) {
            $url = $entry->absoluteUrl();
            if (is_string($url) && $url !== '') {
                $urls[] = $url;
            }
        }
        if ($urls !== []) {
            $this->cacher->invalidateUrls(array_values(array_unique($urls)));
        }
    }

    /**
     * The entries of a collection, localizations included, whose reference field names one of some ids.
     *
     * @param  string  $collection  The collection handle.
     * @param  string  $field  The reference field.
     * @param  list<string>  $ids  The ids it may name.
     * @return list<Entry> The entries.
     */
    private static function naming(string $collection, string $field, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $found = [];
        foreach (Entries::whereCollection($collection)->all() as $entry) {
            if ($entry instanceof Entry && array_intersect(CourseOutline::ids($entry->value($field)), $ids) !== []) {
                $found[] = $entry;
            }
        }

        return $found;
    }
}
