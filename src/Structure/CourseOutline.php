<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Structure;

use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;

/**
 * Resolves where a lesson or topic sits in its course: a lesson's course, the
 * lessons before and after it, and a topic's lesson.
 *
 * Lessons are ordered by the course's `lessons` field. An entry is returned only
 * when it is live (published, and not scheduled or expired in a dated collection)
 * and sits in the collection the reference expects. Stepping through a course
 * skips a lesson that is not live, is not a lesson, or names another course.
 *
 * On a multi-site install the order is shared: it is the origin course's list,
 * found by the origin lesson's id, and each entry returned is its localization
 * in the site of the entry asked about, or the origin entry where that site has
 * none. A lesson listed twice is refused when the course is saved
 * ({@see DistinctLessons}); in a list that holds one anyway, only its first
 * place counts, so the steps never loop.
 */
final class CourseOutline
{
    /**
     * The live course a lesson belongs to, in the lesson's site.
     *
     * @param  Entry  $lesson  A lesson entry, or a localization of one.
     * @return ?Entry The course's localization in the lesson's site, or the course where that site has none; null when the lesson names none or it is missing, not live or not a course.
     */
    public function courseOf(Entry $lesson): ?Entry
    {
        return $this->liveReference($lesson, 'course', Structure::COURSES);
    }

    /**
     * The live lesson a topic belongs to, in the topic's site.
     *
     * @param  Entry  $topic  A topic entry, or a localization of one.
     * @return ?Entry The lesson's localization in the topic's site, or the lesson where that site has none; null when the topic names none or it is missing, not live or not a lesson.
     */
    public function lessonOf(Entry $topic): ?Entry
    {
        return $this->liveReference($topic, 'lesson', Structure::LESSONS);
    }

    /**
     * The nearest live lesson of the same course before this one in its course's order.
     *
     * @param  Entry  $lesson  A lesson entry.
     * @return ?Entry The previous lesson, or null at the start or when the lesson is not in its course.
     */
    public function previousLesson(Entry $lesson): ?Entry
    {
        return $this->neighbor($lesson, -1);
    }

    /**
     * The nearest live lesson of the same course after this one in its course's order.
     *
     * @param  Entry  $lesson  A lesson entry.
     * @return ?Entry The next lesson, or null at the end or when the lesson is not in its course.
     */
    public function nextLesson(Entry $lesson): ?Entry
    {
        return $this->neighbor($lesson, 1);
    }

    /**
     * Step from a lesson through its course's ordered lessons to the first live lesson of that course.
     *
     * @param  Entry  $lesson  A lesson entry.
     * @param  int  $step  -1 to step back, 1 to step forward.
     * @return ?Entry The first such lesson in that direction, or null.
     */
    private function neighbor(Entry $lesson, int $step): ?Entry
    {
        // Find the lesson's place in the order its origin course sets, by its origin's id, with a repeat kept only at its first place
        $course = $this->courseOf($lesson);
        $ids = $course instanceof Entry ? array_values(array_unique(self::ids(self::origin($course)->value('lessons')))) : [];
        $position = array_search(self::origin($lesson)->id(), $ids, true);
        if (! $course instanceof Entry || $position === false) {
            return null;
        }

        // Walk away from it until a live lesson of the same course turns up, in the lesson's site
        $site = self::site($lesson);
        for ($index = $position + $step; $index >= 0 && $index < count($ids); $index += $step) {
            $candidate = self::live(self::inSite(Entries::find($ids[$index]), $site), Structure::LESSONS);
            $candidateCourse = $candidate instanceof Entry ? $this->courseOf($candidate) : null;
            if ($candidateCourse instanceof Entry && self::origin($candidateCourse)->id() === self::origin($course)->id()) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * The live entry a single-entry field refers to.
     *
     * @param  Entry  $entry  The entry holding the field.
     * @param  string  $field  The field handle.
     * @param  string  $collection  The collection the referenced entry must be in.
     * @return ?Entry The referenced entry, or null when there is none, it is not live, or it is in another collection.
     */
    private function liveReference(Entry $entry, string $field, string $collection): ?Entry
    {
        // Read the first id the field holds
        $id = self::ids($entry->value($field))[0] ?? null;
        if ($id === null) {
            return null;
        }

        // Return the entry in the holder's site only when it exists, is live and is in the expected collection
        return self::live(self::inSite(Entries::find($id), self::site($entry)), $collection);
    }

    /**
     * The entry a localization localizes, or the entry itself.
     *
     * @param  Entry  $entry  An entry.
     * @return Entry The entry at the root of its localizations.
     */
    private static function origin(Entry $entry): Entry
    {
        $root = $entry->root();

        return $root instanceof Entry ? $root : $entry;
    }

    /**
     * The handle of the site an entry is in.
     *
     * @param  Entry  $entry  An entry.
     * @return ?string The site handle, or null when the entry names none.
     */
    private static function site(Entry $entry): ?string
    {
        $site = $entry->locale();

        return is_string($site) && $site !== '' ? $site : null;
    }

    /**
     * An entry's localization in a site, or its origin where the site has none.
     *
     * @param  mixed  $entry  The entry a lookup returned.
     * @param  ?string  $site  The site handle, or null to keep the entry as found.
     * @return mixed The localization, the origin entry, or the lookup's result unchanged when it is not an entry.
     */
    private static function inSite(mixed $entry, ?string $site): mixed
    {
        if (! $entry instanceof Entry || $site === null) {
            return $entry;
        }

        $origin = self::origin($entry);

        return $origin->in($site) ?? $origin;
    }

    /**
     * An entry, when it is live and in the given collection.
     *
     * @param  mixed  $entry  The entry a lookup returned.
     * @param  string  $collection  The collection it must be in.
     * @return ?Entry The entry, or null when it is missing, not live or in another collection.
     */
    public static function live(mixed $entry, string $collection): ?Entry
    {
        return $entry instanceof Entry && $entry->collectionHandle() === $collection && $entry->status() === 'published' ? $entry : null;
    }

    /**
     * The entry ids a stored entries-field value holds, in order.
     *
     * An entries field limited to one item stores a string; any other stores a list.
     *
     * @param  mixed  $value  The stored field value.
     * @return list<string> The ids, with anything that is not a non-empty string dropped.
     */
    public static function ids(mixed $value): array
    {
        $values = is_array($value) ? array_values($value) : [$value];

        return array_values(array_filter($values, fn (mixed $id): bool => is_string($id) && $id !== ''));
    }
}
