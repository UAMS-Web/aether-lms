<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Progress;

use Statamic\Contracts\Auth\User;
use Statamic\Contracts\Entries\Collection as CollectionContract;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as Entries;
use UAMSWeb\Aether\Lms\Enrollment\CourseAccess;
use UAMSWeb\Aether\Lms\Features;
use UAMSWeb\Aether\Lms\Quizzes\QuizTaking;
use UAMSWeb\Aether\Lms\Quizzes\Quizzes;
use UAMSWeb\Aether\Lms\Records\Enrollment;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;
use UAMSWeb\Aether\Lms\Structure\CourseOutline;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * A learner's progress through a course: which lessons and topics they have
 * completed, how much of the course that is, and, in a course with linear
 * progression, which lesson they must finish before another opens.
 *
 * Progress is kept per entry as written, not per localization, so completing a
 * lesson in one site completes it in every site. A course's lessons are the
 * live lessons its `lessons` field lists that name it as their course, in that
 * order; progress and course completion count lessons only, not topics. A
 * lesson or topic that owns a live quiz is completed only by passing every
 * such quiz ({@see CompleteOnPassedQuiz}), never by hand.
 *
 * A course's lessons, the quizzes by owner and a learner's completions are
 * worked out once per request and shared by every tag on the page
 * ({@see ProgressMemo}).
 */
final readonly class Progress
{
    /**
     * The course field that turns on linear progression.
     */
    public const string LINEAR = 'linear_progression';

    /**
     * @param  CourseAccess  $access  Resolves a lesson's or topic's course, and who is staff.
     * @param  LearnerRecords  $records  Reads and records completions.
     * @param  ProgressMemo  $memo  Keeps what this request has already worked out.
     */
    public function __construct(
        private CourseAccess $access,
        private LearnerRecords $records,
        private ProgressMemo $memo,
    ) {}

    /**
     * Whether progress is tracked: the progress feature and the collections it needs are on.
     *
     * @return bool True when both the progress and structure features are on.
     */
    public static function enabled(): bool
    {
        return Features::enabled(Features::PROGRESS) && Features::enabled(Features::STRUCTURE);
    }

    /**
     * A live lesson or topic, as written, with its live course.
     *
     * @param  mixed  $entry  An entry, or what a lookup returned.
     * @return ?array{entry: Entry, course: Entry} The entry at the root of its localizations and its course, or null when progress is off or it is not a live lesson or topic of a live course.
     */
    public function step(mixed $entry): ?array
    {
        // Take a live lesson or topic only
        if (! self::enabled() || ! $entry instanceof Entry) {
            return null;
        }

        $live = CourseOutline::live($entry, Structure::LESSONS) ?? CourseOutline::live($entry, Structure::TOPICS);
        $origin = $live instanceof Entry ? CourseAccess::origin($live) : null;
        $course = $origin instanceof Entry ? $this->access->courseFor($origin) : null;

        return $origin instanceof Entry && $course instanceof Entry ? ['entry' => $origin, 'course' => $course] : null;
    }

    /**
     * A course's lessons, in order.
     *
     * @param  Entry  $course  A course entry.
     * @return list<Entry> The live lessons, as written, that the course lists and that name it, each once and in its first place.
     */
    public function lessons(Entry $course): array
    {
        $course = CourseAccess::origin($course);

        return $this->memo->lessons(CourseAccess::entryId($course), fn (): array => $this->resolveLessons($course));
    }

    /**
     * A course's lessons, worked out from its entries.
     *
     * @param  Entry  $course  A course entry, as written.
     * @return list<Entry> The live lessons, as written, that the course lists and that name it, each once and in its first place.
     */
    private function resolveLessons(Entry $course): array
    {
        // Read the order the course as written sets, with a repeat kept at its first place
        $lessons = [];
        foreach (array_unique(CourseOutline::ids($course->value('lessons'))) as $id) {
            // Keep a live lesson that names this course
            $found = Entries::find($id);
            $lesson = CourseOutline::live($found instanceof Entry ? CourseAccess::origin($found) : null, Structure::LESSONS);
            $owner = $lesson instanceof Entry ? $this->access->courseFor($lesson) : null;
            if ($lesson instanceof Entry && $owner instanceof Entry && $owner->id() === $course->id()) {
                $lessons[] = $lesson;
            }
        }

        return $lessons;
    }

    /**
     * The live quizzes a lesson or topic owns.
     *
     * @param  Entry  $entry  A lesson or topic entry.
     * @return list<Entry> The quizzes whose owner is the entry, one per quiz however many sites it is localized in; none when quizzes are off or the site has no quiz collection.
     */
    public function quizzes(Entry $entry): array
    {
        // A site that never created the quiz collection has no quizzes, rather than an error
        if (! Quizzes::enabled() || ! Collection::findByHandle(Quizzes::COLLECTION) instanceof CollectionContract) {
            return [];
        }

        // Look the entry as written up in the index of live quizzes by owner
        $index = $this->memo->quizzes(fn (): array => self::indexQuizzes());

        return $index[CourseAccess::entryId(CourseAccess::origin($entry))] ?? [];
    }

    /**
     * The live quizzes, by the id of the entry that owns them.
     *
     * @return array<string, list<Entry>> The quizzes each owner has, one per quiz however many sites it is localized in.
     */
    private static function indexQuizzes(): array
    {
        // Key each live quiz by its owner, as written, and by its own id, so a localization counts once
        $byOwner = [];
        foreach (Entries::whereCollection(Quizzes::COLLECTION)->all() as $quiz) {
            if ($quiz instanceof Entry && CourseOutline::live($quiz, Quizzes::COLLECTION) instanceof Entry) {
                $owner = QuizTaking::ownerOf($quiz);
                if ($owner instanceof Entry) {
                    $byOwner[CourseAccess::entryId($owner)][QuizTaking::id($quiz)] = $quiz;
                }
            }
        }

        return array_map(array_values(...), $byOwner);
    }

    /**
     * Whether a user has completed a lesson or topic.
     *
     * @param  ?User  $user  The signed-in user, or null for a visitor, who has completed nothing.
     * @param  Entry  $entry  A lesson or topic entry.
     * @return bool True when a completion is recorded for the entry as written.
     */
    public function isComplete(?User $user, Entry $entry): bool
    {
        return $user instanceof User && $this->hasCompleted(CourseAccess::userId($user), CourseAccess::entryId(CourseAccess::origin($entry)));
    }

    /**
     * Whether every live quiz a lesson or topic owns has a passing attempt by the user.
     *
     * @param  string  $userId  The user id.
     * @param  Entry  $entry  A lesson or topic entry.
     * @return bool True when each quiz has an attempt that passed and waits for no review.
     */
    public function passedEveryQuiz(string $userId, Entry $entry): bool
    {
        foreach ($this->quizzes($entry) as $quiz) {
            $passed = $this->records->attempts($userId, QuizTaking::id($quiz))
                ->contains(fn (mixed $attempt): bool => $attempt->passed && ! $attempt->pending_review);
            if (! $passed) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether a course locks each lesson until the one before it is complete.
     *
     * @param  Entry  $course  A course entry.
     * @return bool True when the course as written has linear progression switched on.
     */
    public static function isLinear(Entry $course): bool
    {
        return CourseAccess::origin($course)->value(self::LINEAR) === true;
    }

    /**
     * The lesson a user must finish before a lesson or topic opens to them.
     *
     * In a course with linear progression a lesson opens once every lesson before
     * it is complete, and a topic opens with its lesson. Staff are never locked
     * out, and a visitor, who has completed nothing, may open only the first lesson.
     *
     * @param  ?User  $user  The signed-in user, or null for a visitor.
     * @param  Entry  $entry  A lesson or topic entry.
     * @param  Entry  $course  Its course.
     * @return ?Entry The first earlier lesson, as written, the user has not completed; null when nothing locks the entry.
     */
    public function blocker(?User $user, Entry $entry, Entry $course): ?Entry
    {
        // Lock nothing when progress is off, the course is not linear, or the user is staff
        if (! self::enabled() || ! self::isLinear($course) || $this->access->isStaff($user)) {
            return null;
        }

        // Find the lesson the entry is, or sits in, as written
        $entry = CourseAccess::origin($entry);
        $lesson = $entry;
        if ($entry->collectionHandle() === Structure::TOPICS) {
            $found = Entries::find(CourseOutline::ids($entry->value('lesson'))[0] ?? '');
            $lesson = $found instanceof Entry ? CourseAccess::origin($found) : null;
        }

        $lessonId = $lesson?->id();

        // Return the first lesson before it that the user has not completed
        foreach ($this->lessons($course) as $lesson) {
            if ($lesson->id() === $lessonId) {
                return null;
            }

            if (! $this->isComplete($user, $lesson)) {
                return $lesson;
            }
        }

        return null;
    }

    /**
     * Record that a user completed a lesson or topic, and complete their
     * enrollment in its course once every lesson in it is complete.
     *
     * The course completes, and announces it, once only, and only for a user
     * enrolled in it: an open course takes no enrollment to complete. A course
     * that lists no live lesson never completes.
     *
     * @param  string  $userId  The user id.
     * @param  Entry  $entry  A lesson or topic entry.
     * @param  Entry  $course  Its course.
     */
    public function complete(string $userId, Entry $entry, Entry $course): void
    {
        // Record the entry as written
        $this->records->completeLesson($userId, CourseAccess::entryId(CourseAccess::origin($entry)));

        // Complete the course when it has lessons and none remains
        $this->completeCourseIfDone($userId, $course);
    }

    /**
     * Complete a user's open enrollment in a course whose live lessons they
     * have already completed.
     *
     * A course can lose its last unfinished lesson after the learner finished
     * the rest, when an editor unpublishes it or takes it off the course's list.
     * Nothing the learner does then completes a lesson, so the guard and the
     * progress tag call this when the learner next opens the course, one of its
     * lessons or topics, or a page showing their progress. It reads the
     * enrollment first and stops there unless it is open, so a visit costs one
     * query for a learner with nothing to settle.
     *
     * @param  ?User  $user  The signed-in user, or null for a visitor, who has nothing to settle.
     * @param  Entry  $course  A course entry.
     */
    public function settle(?User $user, Entry $course): void
    {
        // Leave a visitor alone, and everyone when progress is off
        if (! $user instanceof User || ! self::enabled()) {
            return;
        }

        // Look only at an enrollment still open
        $userId = CourseAccess::userId($user);
        $enrollment = $this->records->enrollment($userId, CourseAccess::entryId(CourseAccess::origin($course)));
        if (! $enrollment instanceof Enrollment || $enrollment->completed_at !== null) {
            return;
        }

        $this->completeCourseIfDone($userId, $course);
    }

    /**
     * Complete a user's enrollment in a course once it has lessons and the user has completed every one.
     *
     * @param  string  $userId  The user id.
     * @param  Entry  $course  A course entry.
     */
    private function completeCourseIfDone(string $userId, Entry $course): void
    {
        $counts = $this->counts($userId, $course);
        if ($counts['total'] > 0 && $counts['completed'] === $counts['total']) {
            $this->records->completeCourse($userId, CourseAccess::entryId(CourseAccess::origin($course)));
        }
    }

    /**
     * How much of a course a user has completed.
     *
     * @param  ?User  $user  The signed-in user, or null for a visitor, who has completed nothing.
     * @param  Entry  $course  A course entry.
     * @return array{percent: float, completed: int, total: int} The share of the course's lessons completed, as a percentage, and the counts behind it; 0% for a course with no lessons.
     */
    public function of(?User $user, Entry $course): array
    {
        $counts = $user instanceof User ? $this->counts(CourseAccess::userId($user), $course) : ['completed' => 0, 'total' => count($this->lessons($course))];

        return [
            'percent' => $counts['total'] === 0 ? 0.0 : round($counts['completed'] / $counts['total'] * 100, 2),
            'completed' => $counts['completed'],
            'total' => $counts['total'],
        ];
    }

    /**
     * How many of a course's lessons a user has completed, and how many it has.
     *
     * @param  string  $userId  The user id.
     * @param  Entry  $course  A course entry.
     * @return array{completed: int, total: int} The counts.
     */
    private function counts(string $userId, Entry $course): array
    {
        $lessons = $this->lessons($course);
        $completed = count(array_filter($lessons, fn (Entry $lesson): bool => $this->hasCompleted($userId, CourseAccess::entryId($lesson))));

        return ['completed' => $completed, 'total' => count($lessons)];
    }

    /**
     * Whether a user has completed an entry, reading their completions once per request.
     *
     * @param  string  $userId  The user id.
     * @param  string  $entryId  The entry id, as written.
     * @return bool True when a completion is recorded.
     */
    private function hasCompleted(string $userId, string $entryId): bool
    {
        return $this->memo->hasCompleted($userId, $entryId, fn (): array => array_values(array_filter(
            $this->records->completions($userId)->pluck('entry_id')->all(),
            is_string(...),
        )));
    }
}
