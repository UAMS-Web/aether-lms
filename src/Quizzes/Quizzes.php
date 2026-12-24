<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Quizzes;

use Statamic\Facades\Blueprint;
use UAMSWeb\Aether\Lms\Features;

/**
 * The quiz collection: its handle and its blueprint.
 *
 * Like the course structure's collections, the collection lives in the host's
 * content and is created by `php artisan aether-lms:install-collections`; its
 * blueprint is served from this add-on. A quiz belongs to a course, lesson or
 * topic, so it is served only when both the `structure` and the `quizzes`
 * features are on.
 */
final class Quizzes
{
    /**
     * The collection of quizzes.
     */
    public const string COLLECTION = 'lms_quizzes';

    /**
     * The title the collection is created with.
     */
    public const string TITLE = 'Quizzes';

    /**
     * Whether quizzes are on: the `quizzes` feature, and the `structure` feature their owners need.
     *
     * @return bool True when both are on.
     */
    public static function enabled(): bool
    {
        return Features::enabled(Features::STRUCTURE) && Features::enabled(Features::QUIZZES);
    }

    /**
     * Serve the quiz blueprint as the collection's own, unless quizzes are off.
     *
     * @return bool True when the blueprint was registered.
     */
    public static function registerBlueprints(): bool
    {
        if (! self::enabled()) {
            return false;
        }

        Blueprint::addNamespace('collections.'.self::COLLECTION, self::blueprintPath());

        return true;
    }

    /**
     * The directory holding the quiz blueprint.
     *
     * @return string The absolute directory path.
     */
    public static function blueprintPath(): string
    {
        return dirname(__DIR__, 2).'/resources/collection-blueprints/'.self::COLLECTION;
    }
}
