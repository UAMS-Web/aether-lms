<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Tags;

use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\User;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Lms\Enrollment\CourseAccess;
use UAMSWeb\Aether\Lms\Enrollment\EnrollmentGuard;
use UAMSWeb\Aether\Lms\Enrollment\EnrollmentState;
use UAMSWeb\Aether\Lms\Progress\CompleteController;
use UAMSWeb\Aether\Lms\Progress\Progress;

/**
 * `{{ lms_complete }}`: the control that marks a lesson or topic complete, or
 * what the user must do first.
 *
 * It takes the entry from its `entry` parameter, or from the page it is on, and
 * renders nothing unless that is a live lesson or topic of a live course and
 * progress is on. It renders the add-on's `complete` view, or, as a pair, the
 * site's own markup with the same values. A page that renders it is sent
 * uncacheable, since what it shows depends on who asks.
 */
final class LmsComplete extends Tags
{
    /**
     * The tag's handle.
     *
     * @var string
     */
    protected static $handle = 'lms_complete';

    /**
     * Render the control for the entry.
     *
     * @return string The markup, or an empty string when there is nothing to complete.
     */
    public function index(): string
    {
        // Find the lesson or topic the tag names, or the page it is on, and its course
        $id = $this->params->get('entry') ?? $this->context->get('id');
        $progress = app(Progress::class);
        $found = is_scalar($id) || $id instanceof \Stringable ? Entries::find((string) $id) : null;
        $step = $progress->step($found);
        if (! $found instanceof Entry || $step === null) {
            return '';
        }

        // Keep the page out of every cache: what it shows depends on who asks
        request()->attributes->set(EnrollmentGuard::PER_USER, true);

        // Gather what the user may do with the entry
        ['entry' => $entry, 'course' => $course] = $step;
        $user = User::current();
        $entryId = CourseAccess::entryId($entry);
        $blocker = $progress->blocker($user, $entry, $course);
        $refusal = session(CompleteController::refusalKey($entryId));
        $values = [
            'entry_id' => $entryId,
            'entry_type' => $entry->collectionHandle() === 'lms_topics' ? 'topic' : 'lesson',
            'submit_url' => route(CompleteController::ROUTE, ['entry' => $entryId]),
            'completed' => $progress->isComplete($user, $entry),
            'signed_in' => $user !== null,
            'can_view' => app(CourseAccess::class)->canView($user, $course),
            'has_quiz' => $progress->quizzes($entry) !== [],
            'locked' => $blocker instanceof Entry,
            'locked_by_title' => $blocker instanceof Entry ? self::title($blocker) : null,
            'locked_by_url' => $blocker instanceof Entry ? CourseAccess::url(CourseAccess::inSite($blocker, $found)) : null,
            'refusal' => is_string($refusal) ? $refusal : null,
            'login_url' => EnrollmentState::loginUrl(request()->getRequestUri()),
        ];

        // Render the site's own markup for a pair, and the add-on's view otherwise
        if ($this->isPair) {
            return "{$this->parse($values)}";
        }

        $content = response()->view('aether-lms::complete', $values)->getContent();

        return is_string($content) ? $content : '';
    }

    /**
     * An entry's title.
     *
     * @param  Entry  $entry  An entry.
     * @return string Its title, or its id when it has none.
     */
    private static function title(Entry $entry): string
    {
        $title = $entry->get('title');

        return is_string($title) && $title !== '' ? $title : CourseAccess::entryId($entry);
    }
}
