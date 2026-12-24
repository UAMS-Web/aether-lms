<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Views;

use Illuminate\Contracts\View\Factory;
use Illuminate\Http\Response;
use Statamic\View\View;

/**
 * A page the add-on draws by itself, such as the locked or not-enrolled page, inside the site's layout.
 *
 * The page's view is rendered first, then placed in the add-on's `page` template
 * within the layout `aether-lms.views.layout` names (`layout` by default), so it
 * carries the site's header, footer and styles. Where the site has no such
 * layout, the `standalone` document holds it instead. Either way it is marked
 * noindex, since it stands in for content a search engine should not list.
 */
final class PageView
{
    /**
     * Draw a page.
     *
     * @param  string  $view  The add-on view to draw, such as `locked`.
     * @param  array<string, mixed>  $data  The view's values.
     * @param  string  $title  The page's title.
     * @param  int  $status  The HTTP status.
     * @return Response The page.
     */
    public static function response(string $view, array $data, string $title, int $status): Response
    {
        // Draw the page's own content
        $content = self::render('aether-lms::'.$view, $data);
        $values = ['title' => $title, 'response_code' => $status, 'lms_view' => $view, 'lms_content' => $content];

        // Place it in the site's layout, or in a document of its own where the site has none
        $layout = self::layout();
        if ($layout !== null) {
            $page = new View;
            $page->template('aether-lms::page');
            $page->layout($layout);
            $page->with($values);
            $html = $page->render();
        } else {
            $html = self::render('aether-lms::standalone', $values);
        }

        return response($html, $status)->header('X-Robots-Tag', 'noindex');
    }

    /**
     * Draw the page that explains why a user may not view a course's content.
     *
     * @param  array<string, mixed>  $data  The values `EnrollmentState::for()` gives, with `page_title` for a lesson or topic.
     * @return Response The page, answered 403.
     */
    public static function notEnrolled(array $data): Response
    {
        $name = $data['page_title'] ?? $data['course_title'] ?? '';

        return self::response('not-enrolled', $data, (is_string($name) ? $name : '').': enrollment required', 403);
    }

    /**
     * Render a Blade or Antlers view on its own.
     *
     * @param  string  $name  The view's name.
     * @param  array<string, mixed>  $data  Its values.
     * @return string The markup.
     */
    private static function render(string $name, array $data): string
    {
        $content = response()->view($name, $data)->getContent();

        return is_string($content) ? $content : '';
    }

    /**
     * The site layout to draw a page in.
     *
     * @return ?string The layout's name, or null when it is unset or the site has no such view, looked for as Statamic looks: under `layouts/` first.
     */
    public static function layout(): ?string
    {
        $layout = config('aether-lms.views.layout', 'layout');
        $views = app(Factory::class);

        return is_string($layout) && $layout !== '' && ($views->exists('layouts.'.$layout) || $views->exists($layout)) ? $layout : null;
    }
}
