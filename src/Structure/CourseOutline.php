<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Structure;

use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;

/**
 * Resolves where a lesson or topic sits in its course: a lesson's course, the
 * lessons before and after it, and a topic's lesson.
 *
 * Lessons are ordered by the course's `lessons` field. An unpublished entry is
 * never returned, and an unpublished lesson is skipped when stepping through a
 * course.
 */
final class CourseOutline
{
    /**
     * The published course a lesson belongs to.
     *
     * @param  Entry  $lesson  A lesson entry.
     * @return ?Entry The course, or null when the lesson names none or it is missing or unpublished.
     */
    public function courseOf(Entry $lesson): ?Entry
    {
        return $this->publishedReference($lesson, 'course');
    }

    /**
     * The published lesson a topic belongs to.
     *
     * @param  Entry  $topic  A topic entry.
     * @return ?Entry The lesson, or null when the topic names none or it is missing or unpublished.
     */
    public function lessonOf(Entry $topic): ?Entry
    {
        return $this->publishedReference($topic, 'lesson');
    }

    /**
     * The nearest published lesson before this one in its course's order.
     *
     * @param  Entry  $lesson  A lesson entry.
     * @return ?Entry The previous lesson, or null at the start or when the lesson is not in its course.
     */
    public function previousLesson(Entry $lesson): ?Entry
    {
        return $this->neighbor($lesson, -1);
    }

    /**
     * The nearest published lesson after this one in its course's order.
     *
     * @param  Entry  $lesson  A lesson entry.
     * @return ?Entry The next lesson, or null at the end or when the lesson is not in its course.
     */
    public function nextLesson(Entry $lesson): ?Entry
    {
        return $this->neighbor($lesson, 1);
    }

    /**
     * Step from a lesson through its course's ordered lessons to the first published one.
     *
     * @param  Entry  $lesson  A lesson entry.
     * @param  int  $step  -1 to step back, 1 to step forward.
     * @return ?Entry The first published lesson in that direction, or null.
     */
    private function neighbor(Entry $lesson, int $step): ?Entry
    {
        // Find the lesson's place in its course's order
        $course = $this->courseOf($lesson);
        $ids = $course instanceof Entry ? self::ids($course->value('lessons')) : [];
        $position = array_search($lesson->id(), $ids, true);
        if ($position === false) {
            return null;
        }

        // Walk away from it until a published lesson turns up
        for ($index = $position + $step; $index >= 0 && $index < count($ids); $index += $step) {
            $candidate = Entries::find($ids[$index]);
            if ($candidate instanceof Entry && $candidate->published()) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * The published entry a single-entry field refers to.
     *
     * @param  Entry  $entry  The entry holding the field.
     * @param  string  $field  The field handle.
     * @return ?Entry The referenced entry, or null when there is none or it is unpublished.
     */
    private function publishedReference(Entry $entry, string $field): ?Entry
    {
        // Read the first id the field holds
        $id = self::ids($entry->value($field))[0] ?? null;
        if ($id === null) {
            return null;
        }

        // Return the entry only when it exists and is published
        $referenced = Entries::find($id);

        return $referenced instanceof Entry && $referenced->published() ? $referenced : null;
    }

    /**
     * The entry ids a stored entries-field value holds, in order.
     *
     * An entries field limited to one item stores a string; any other stores a list.
     *
     * @param  mixed  $value  The stored field value.
     * @return list<string> The ids, with anything that is not a non-empty string dropped.
     */
    private static function ids(mixed $value): array
    {
        $values = is_array($value) ? array_values($value) : [$value];

        return array_values(array_filter($values, fn (mixed $id): bool => is_string($id) && $id !== ''));
    }
}
