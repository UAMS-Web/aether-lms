<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Tags;

use Statamic\Tags\Tags;
use UAMSWeb\Aether\Lms\Views\Stylesheet;

/**
 * `{{ lms_styles }}`: a link to the add-on's front-end stylesheet, once per page.
 *
 * Each of the add-on's page views calls it, so a page drawing several of them
 * links the stylesheet once. A host that builds `resources/css/lms.css` into its
 * own styles leaves it out with `aether-lms.views.stylesheet` set to false.
 */
final class LmsStyles extends Tags
{
    /**
     * The tag's handle.
     *
     * @var string
     */
    protected static $handle = 'lms_styles';

    /**
     * The request attribute that records the link was written.
     */
    public const string WRITTEN = 'aether-lms.stylesheet-linked';

    /**
     * Write the link the first time on a page.
     *
     * @return string The link, or an empty string.
     */
    public function index(): string
    {
        if (config('aether-lms.views.stylesheet', true) === false || request()->attributes->get(self::WRITTEN) === true) {
            return '';
        }

        request()->attributes->set(self::WRITTEN, true);

        return '<link rel="stylesheet" href="'.e(Stylesheet::url()).'">';
    }
}
