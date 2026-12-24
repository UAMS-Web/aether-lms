<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Certificates;

use Statamic\Entries\Entry;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as Entries;
use UAMSWeb\Aether\Lms\Enrollment\CourseAccess;
use UAMSWeb\Aether\Lms\Features;
use UAMSWeb\Aether\Lms\Structure\CourseOutline;

/**
 * The certificate collection: its handle, its blueprint, and the template a course issues.
 *
 * Like the course structure's collections, the collection lives in the host's
 * content and is created by `php artisan aether-lms:install-collections`; its
 * blueprint is served from this add-on. A template names the course it belongs
 * to, so it is served only when both the `structure` and the `certificates`
 * features are on.
 */
final class Certificates
{
    /**
     * The collection of certificate templates.
     */
    public const string COLLECTION = 'lms_certificates';

    /**
     * The title the collection is created with.
     */
    public const string TITLE = 'Certificates';

    /**
     * Whether certificates are on: the `certificates` feature, and the `structure` feature their courses need.
     *
     * @return bool True when both are on.
     */
    public static function enabled(): bool
    {
        return Features::enabled(Features::STRUCTURE) && Features::enabled(Features::CERTIFICATES);
    }

    /**
     * Serve the certificate blueprint as the collection's own, unless certificates are off.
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
     * The directory holding the certificate blueprint.
     *
     * @return string The absolute directory path.
     */
    public static function blueprintPath(): string
    {
        return dirname(__DIR__, 2).'/resources/collection-blueprints/'.self::COLLECTION;
    }

    /**
     * The published template that names a course, read from the templates in their origin site.
     *
     * When more than one names the course, the first by id is used, so the choice
     * does not depend on the order the Stache returns them in.
     *
     * @param  string  $courseId  The origin course's id.
     * @return ?Entry The template, or null when the course has none or the site has no certificate collection.
     */
    public static function templateFor(string $courseId): ?Entry
    {
        // Find none on a site that has not created the collection, rather than failing the completion
        if (Collection::find(self::COLLECTION) === null) {
            return null;
        }

        // Keep each published origin template that names the course, by id
        $templates = [];
        foreach (Entries::whereCollection(self::COLLECTION)->all() as $template) {
            if ($template instanceof Entry && $template->published() && ! $template->hasOrigin()
                && in_array($courseId, CourseOutline::ids($template->value('course')), true)) {
                $templates[CourseAccess::entryId($template)] = $template;
            }
        }

        // Use the first by id
        ksort($templates, SORT_STRING);

        return $templates === [] ? null : reset($templates);
    }
}
