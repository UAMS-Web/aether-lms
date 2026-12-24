<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Views;

/**
 * The add-on's front-end stylesheet, `resources/css/lms.css`.
 */
final class Stylesheet
{
    /**
     * The stylesheet's path.
     *
     * @return string The absolute path.
     */
    public static function path(): string
    {
        return dirname(__DIR__, 2).'/resources/css/lms.css';
    }

    /**
     * The stylesheet's contents.
     *
     * @return string The CSS.
     */
    public static function contents(): string
    {
        $contents = file_get_contents(self::path());

        if ($contents === false) {
            throw new \RuntimeException('Aether LMS cannot read its stylesheet at '.self::path());
        }

        return $contents;
    }

    /**
     * A short hash of the contents, which changes whenever they do.
     *
     * @return string The version.
     */
    public static function version(): string
    {
        return substr(hash('sha256', self::contents()), 0, 12);
    }

    /**
     * The address that serves the current version.
     *
     * @return string The address.
     */
    public static function url(): string
    {
        return route(StylesheetController::ROUTE, ['v' => self::version()]);
    }
}
