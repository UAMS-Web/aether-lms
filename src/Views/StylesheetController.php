<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Views;

use Illuminate\Http\Response;

/**
 * The add-on's front-end stylesheet: `GET /!/aether-lms/assets/lms.css`.
 *
 * Served from the installed add-on, so the styles always match the views that
 * use them and no publishing step can leave them behind. A request carrying the
 * current version, as {@see Stylesheet::url()} writes it, is cached for a year.
 */
final readonly class StylesheetController
{
    /**
     * The route's name.
     */
    public const string ROUTE = 'statamic.aether-lms.stylesheet';

    /**
     * Serve the stylesheet.
     *
     * @return Response The stylesheet.
     */
    public function __invoke(): Response
    {
        $current = request()->query('v') === Stylesheet::version();

        return response(Stylesheet::contents(), 200, [
            'Content-Type' => 'text/css; charset=utf-8',
            'Cache-Control' => $current ? 'public, max-age=31536000, immutable' : 'public, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
