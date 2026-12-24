<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Tags;

use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\User;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Lms\Enrollment\EnrollmentState;
use UAMSWeb\Aether\Lms\Features;
use UAMSWeb\Aether\Lms\Structure\CourseOutline;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * `{{ lms_enroll }}`: the enroll control for a course.
 *
 * Alone, it renders the add-on's `enroll` view: an enroll button for a signed-in
 * user and a free course, a sign-in link for a visitor, and a note for an
 * enrolled user or a closed course. As a pair, it renders its contents with the
 * values that view reads, for a site that draws its own control. It names the
 * course with `course="<id>"`, or reads the current entry's id on a course page.
 * It renders nothing when enrollment is switched off or the id names no live course.
 */
final class LmsEnroll extends Tags
{
    /**
     * The tag's handle.
     *
     * @var string
     */
    protected static $handle = 'lms_enroll';

    /**
     * Render the enroll control.
     *
     * @return string The control, or an empty string.
     */
    public function index(): string
    {
        // Find the course the tag names, or the page it is on
        $id = $this->params->get('course') ?? $this->context->get('id');
        $course = is_scalar($id) || $id instanceof \Stringable ? CourseOutline::live(Entries::find((string) $id), Structure::COURSES) : null;
        if (! Features::enabled(Features::ENROLLMENT) || ! $course instanceof Entry) {
            return '';
        }

        // Render the site's own markup for a pair, and the add-on's view otherwise
        $values = app(EnrollmentState::class)->for($course, User::current());
        if ($this->isPair) {
            // Statamic declares a string and returns an AntlersString; interpolating converts either
            return "{$this->parse($values)}";
        }

        // Render the add-on's view, or the site's copy of it, the way the explanation page is rendered
        $content = response()->view('aether-lms::enroll', $values)->getContent();

        return is_string($content) ? $content : '';
    }
}
