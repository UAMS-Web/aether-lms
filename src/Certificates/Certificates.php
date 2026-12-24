<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Certificates;

use Illuminate\Support\Facades\Log;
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
     * The origin ids of the entries a template names, so a course picked in another site still matches.
     *
     * @param  list<string>  $ids  The ids the template's course field holds.
     * @return list<string> Each one's origin id, or the id itself when it names no entry.
     */
    private static function originIds(array $ids): array
    {
        return array_map(static function (string $id): string {
            $entry = Entries::find($id);

            return $entry instanceof Entry ? CourseAccess::entryId(CourseAccess::origin($entry)) : $id;
        }, $ids);
    }

    /**
     * The timezone a new certificate's date is printed in: `certificates.timezone`, or the application's.
     *
     * A value PHP does not know as a timezone is logged and the application's
     * zone used instead, so a mistyped setting never stops a certificate.
     *
     * @return string The timezone identifier, such as `America/Chicago`.
     */
    public static function timezone(): string
    {
        // Take the configured zone, saying so when it is not one PHP knows
        $zone = config('aether-lms.certificates.timezone');
        if (is_string($zone) && $zone !== '') {
            if (self::isTimezone($zone)) {
                return $zone;
            }

            Log::warning('Aether LMS printed a certificate date in the application timezone: aether-lms.certificates.timezone is not a timezone PHP knows.', ['timezone' => $zone]);
        }

        // Fall back to the application's zone
        $application = config('app.timezone');

        return is_string($application) && $application !== '' ? $application : 'UTC';
    }

    /**
     * Whether PHP accepts a timezone by this name, including an alias such as `US/Central` where the server's timezone database holds it.
     *
     * @param  string  $zone  The name.
     * @return bool True when PHP accepts it.
     */
    public static function isTimezone(string $zone): bool
    {
        try {
            new \DateTimeZone($zone);

            return true;
        } catch (\Exception) {
            return false;
        }
    }

    /**
     * The seconds a render may take before it gives up: `certificates.browsershot.timeout`, or 60.
     *
     * @return int The timeout.
     */
    public static function renderTimeout(): int
    {
        $timeout = config('aether-lms.certificates.browsershot.timeout');

        return is_int($timeout) && $timeout > 0 ? $timeout : 60;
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
                && in_array($courseId, self::originIds(CourseOutline::ids($template->value('course'))), true)) {
                $templates[CourseAccess::entryId($template)] = $template;
            }
        }

        // Use the first by id
        ksort($templates, SORT_STRING);

        return $templates === [] ? null : reset($templates);
    }
}
