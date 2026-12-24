<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Structure;

use Statamic\Facades\Blueprint;
use UAMSWeb\Aether\Lms\Features;

/**
 * The course, lesson and topic collections: their handles, their blueprints and
 * the course access modes.
 *
 * A Stache store reads one directory, so the collections themselves live in the
 * host's content and are created by `php artisan aether-lms:install-collections`.
 * Their blueprints are served from this add-on under each collection's own
 * namespace, so a host edits neither.
 */
final class Structure
{
    /**
     * The collection of courses.
     */
    public const string COURSES = 'lms_courses';

    /**
     * The collection of lessons, each belonging to one course.
     */
    public const string LESSONS = 'lms_lessons';

    /**
     * The collection of topics, each belonging to one lesson.
     */
    public const string TOPICS = 'lms_topics';

    /**
     * The template each collection's entries render, which the install command sets on a collection it creates.
     */
    public const array TEMPLATES = [
        self::COURSES => 'aether-lms::course',
        self::LESSONS => 'aether-lms::lesson',
        self::TOPICS => 'aether-lms::topic',
    ];

    /**
     * Each collection's handle and the title it is created with.
     */
    public const array COLLECTIONS = [
        self::COURSES => 'Courses',
        self::LESSONS => 'Lessons',
        self::TOPICS => 'Topics',
    ];

    /**
     * The course access modes, in the order the course blueprint offers them.
     */
    public const array ACCESS_MODES = ['open', 'free', 'closed'];

    /**
     * Serve the three collections' blueprints as their own, unless the
     * `structure` feature is off.
     *
     * @return bool True when the blueprints were registered.
     */
    public static function registerBlueprints(): bool
    {
        // Leave the blueprints unserved when the structure feature is off
        if (! Features::enabled(Features::STRUCTURE)) {
            return false;
        }

        // Serve each collection's blueprints from this add-on, under the collection's namespace
        foreach (array_keys(self::COLLECTIONS) as $collection) {
            Blueprint::addNamespace("collections.{$collection}", self::blueprintPath($collection));
        }

        return true;
    }

    /**
     * The directory holding a collection's blueprints.
     *
     * @param  string  $collection  The collection handle.
     * @return string The absolute directory path.
     */
    public static function blueprintPath(string $collection): string
    {
        return dirname(__DIR__, 2)."/resources/collection-blueprints/{$collection}";
    }
}
