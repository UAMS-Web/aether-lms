<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Records;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use UAMSWeb\Aether\Lms\Events\CourseCompleted;
use UAMSWeb\Aether\Lms\Events\LearnerEnrolled;
use UAMSWeb\Aether\Lms\Events\LessonCompleted;
use UAMSWeb\Aether\Lms\Events\QuizPassed;
use UAMSWeb\Aether\Lms\Progress\ProgressMemo;

/**
 * The one place that reads and writes a learner's enrollments, completed lessons
 * and topics, and quiz attempts, so no feature reads a table directly.
 *
 * Enrolling and completing are idempotent: the row is written with an insert that
 * a unique constraint turns into a no-op when it already exists, and the event
 * fires only when a row was written. Two requests making the same call at once
 * therefore leave one row and fire one event, provided neither call runs inside a
 * transaction that already read the row.
 *
 * Ids compare case-sensitively on every supported database
 * ({@see LearnerIds::collation()}).
 */
final class LearnerRecords
{
    /**
     * Enroll a learner in a course, once.
     *
     * An enrollment the learner had through a user group becomes their own, so it
     * outlasts their membership.
     *
     * @param  string  $userId  The Statamic user id.
     * @param  string  $courseId  The course entry id.
     * @return Enrollment The enrollment, new or existing.
     */
    public function enroll(string $userId, string $courseId): Enrollment
    {
        // Write the row unless the learner is already enrolled
        $written = $this->insert($userId, $courseId, byGroup: false);

        // Make an enrollment through a group the learner's own
        if ($written === 0) {
            Enrollment::query()->where('user_id', $userId)->where('course_id', $courseId)->where('by_group', true)->update(['by_group' => false]);
        }

        return $this->announce($userId, $courseId, $written);
    }

    /**
     * Enroll a learner in a course through one of its user groups, once.
     *
     * The row lets the learner in only while they belong to one of the course's
     * groups. A learner already enrolled keeps the row they have, and is not
     * written to again.
     *
     * @param  string  $userId  The Statamic user id.
     * @param  string  $courseId  The course entry id.
     * @return bool True when this call wrote the row.
     */
    public function enrollThroughGroup(string $userId, string $courseId): bool
    {
        // Read before writing, as a member opening each lesson asks every time
        if (Enrollment::query()->where('user_id', $userId)->where('course_id', $courseId)->exists()) {
            return false;
        }

        // Write the row unless a request in between already did
        $written = $this->insert($userId, $courseId, byGroup: true);
        $this->announce($userId, $courseId, $written);

        return $written === 1;
    }

    /**
     * Write an enrollment row unless one exists.
     *
     * @param  string  $userId  The Statamic user id.
     * @param  string  $courseId  The course entry id.
     * @param  bool  $byGroup  Whether the row comes from a user group.
     * @return int 1 when the row was written, 0 when it already existed.
     */
    private function insert(string $userId, string $courseId, bool $byGroup): int
    {
        return Enrollment::query()->insertOrIgnore([
            'user_id' => $userId,
            'course_id' => $courseId,
            'enrolled_at' => Date::now(),
            'by_group' => $byGroup,
        ]);
    }

    /**
     * Read an enrollment back, announcing it when the call that wrote it was this one.
     *
     * @param  string  $userId  The Statamic user id.
     * @param  string  $courseId  The course entry id.
     * @param  int  $written  How many rows the insert wrote.
     * @return Enrollment The enrollment.
     */
    private function announce(string $userId, string $courseId, int $written): Enrollment
    {
        $enrollment = Enrollment::query()->where('user_id', $userId)->where('course_id', $courseId)->sole();
        if ($written === 1) {
            event(new LearnerEnrolled($enrollment));
        }

        return $enrollment;
    }

    /**
     * Mark a learner's enrollment in a course complete, once.
     *
     * @param  string  $userId  The Statamic user id.
     * @param  string  $courseId  The course entry id.
     * @return ?Enrollment The enrollment, or null when the learner is not enrolled in the course.
     */
    public function completeCourse(string $userId, string $courseId): ?Enrollment
    {
        // Set the completion date unless it is already set
        $written = Enrollment::query()
            ->where('user_id', $userId)
            ->where('course_id', $courseId)
            ->whereNull('completed_at')
            ->update(['completed_at' => Date::now()]);

        // Read the row back, and announce it only when this call completed it
        $enrollment = Enrollment::query()->where('user_id', $userId)->where('course_id', $courseId)->first();
        if ($enrollment instanceof Enrollment && $written === 1) {
            event(new CourseCompleted($enrollment));
        }

        return $enrollment;
    }

    /**
     * Record that a learner completed a lesson or topic, once.
     *
     * @param  string  $userId  The Statamic user id.
     * @param  string  $entryId  The lesson or topic entry id.
     * @return Completion The completion, new or existing.
     */
    public function completeLesson(string $userId, string $entryId): Completion
    {
        // Write the row unless the learner already completed the entry
        $written = Completion::query()->insertOrIgnore([
            'user_id' => $userId,
            'entry_id' => $entryId,
            'completed_at' => Date::now(),
        ]);

        // Forget the completions this request has read for the learner
        app(ProgressMemo::class)->forgetCompletions($userId);

        // Read the row back, and announce it only when this call wrote it
        $completion = Completion::query()->where('user_id', $userId)->where('entry_id', $entryId)->sole();
        if ($written === 1) {
            event(new LessonCompleted($completion));
        }

        return $completion;
    }

    /**
     * Record a quiz attempt. Every attempt is kept, its score and percentage
     * rounded to the two decimal places the table stores, so the attempt returned
     * and announced is the one a later read finds.
     *
     * @param  string  $userId  The Statamic user id.
     * @param  string  $quizId  The quiz entry id.
     * @param  float  $score  The points earned.
     * @param  float  $percentage  The percentage score.
     * @param  bool  $passed  Whether the attempt met the pass threshold.
     * @param  bool  $pendingReview  Whether an answer waits for a person to grade it.
     * @param  ?array<string, mixed>  $answers  What the learner submitted, keyed by question, or null to keep none.
     * @return QuizAttempt The attempt.
     */
    public function recordAttempt(string $userId, string $quizId, float $score, float $percentage, bool $passed, bool $pendingReview, ?array $answers = null): QuizAttempt
    {
        // Write the attempt
        $attempt = new QuizAttempt;
        $attempt->user_id = $userId;
        $attempt->quiz_id = $quizId;
        $attempt->score = round($score, 2);
        $attempt->percentage = round($percentage, 2);
        $attempt->passed = $passed;
        $attempt->pending_review = $pendingReview;
        $attempt->answers = $answers;
        $attempt->submitted_at = Date::now()->toImmutable();
        $attempt->save();

        // Announce a pass that no review can still overturn
        if ($passed && ! $pendingReview) {
            event(new QuizPassed($attempt));
        }

        return $attempt;
    }

    /**
     * Record a person's mark on an attempt that was pending review, which finishes it.
     *
     * The attempt keeps its submitted score and answers; its percentage becomes
     * the mark, and a pass announces {@see QuizPassed}, which completes the
     * quiz's lesson or topic as a pass on a quiz with no free-text question does.
     *
     * @param  QuizAttempt  $attempt  The attempt, which must be pending review.
     * @param  float  $percentage  The mark, from 0 to 100.
     * @param  bool  $passed  Whether the mark meets the quiz's pass threshold.
     * @param  string  $reviewerId  The id of the user recording the mark.
     * @return QuizAttempt The attempt, marked.
     *
     * @throws \LogicException When the attempt is not pending review.
     */
    public function markAttempt(QuizAttempt $attempt, float $percentage, bool $passed, string $reviewerId): QuizAttempt
    {
        // Record the mark, the reviewer and when, only while the attempt still waits for one, so two marks at once announce one pass
        $written = QuizAttempt::query()->whereKey($attempt->id)->where('pending_review', true)->update([
            'percentage' => round($percentage, 2),
            'passed' => $passed,
            'pending_review' => false,
            'reviewed_at' => Date::now(),
            'reviewed_by' => $reviewerId,
        ]);
        if ($written !== 1) {
            throw new \LogicException("Quiz attempt {$attempt->id} is not pending review.");
        }
        $attempt->refresh();

        // Announce the pass, now that no review can overturn it
        if ($passed) {
            event(new QuizPassed($attempt));
        }

        return $attempt;
    }

    /**
     * A learner's enrollment in a course.
     *
     * @param  string  $userId  The Statamic user id.
     * @param  string  $courseId  The course entry id.
     * @return ?Enrollment The enrollment, or null when the learner is not enrolled.
     */
    public function enrollment(string $userId, string $courseId): ?Enrollment
    {
        return Enrollment::query()->where('user_id', $userId)->where('course_id', $courseId)->first();
    }

    /**
     * Whether a learner has completed a lesson or topic.
     *
     * @param  string  $userId  The Statamic user id.
     * @param  string  $entryId  The lesson or topic entry id.
     * @return bool True when a completion is recorded.
     */
    public function hasCompleted(string $userId, string $entryId): bool
    {
        return Completion::query()->where('user_id', $userId)->where('entry_id', $entryId)->exists();
    }

    /**
     * A learner's enrollments, newest first.
     *
     * @param  string  $userId  The Statamic user id.
     * @return Collection<int, Enrollment> The enrollments, by enrollment date, latest first.
     */
    public function enrollments(string $userId): Collection
    {
        // The id breaks a tie within one second, for a database whose plan does not already return ties in that order
        return Enrollment::query()->where('user_id', $userId)->orderByDesc('enrolled_at')->orderByDesc('id')->get();
    }

    /**
     * The lessons and topics a learner has completed, newest first.
     *
     * @param  string  $userId  The Statamic user id.
     * @return Collection<int, Completion> The completions, by completion date, latest first.
     */
    public function completions(string $userId): Collection
    {
        return Completion::query()->where('user_id', $userId)->orderByDesc('completed_at')->orderByDesc('id')->get();
    }

    /**
     * A learner's quiz attempts, newest first, for every quiz or one.
     *
     * @param  string  $userId  The Statamic user id.
     * @param  ?string  $quizId  The quiz entry id, or null for every quiz.
     * @return Collection<int, QuizAttempt> The attempts, by submission date, latest first.
     */
    public function attempts(string $userId, ?string $quizId = null): Collection
    {
        return QuizAttempt::query()
            ->where('user_id', $userId)
            ->when($quizId !== null, fn ($query) => $query->where('quiz_id', $quizId))
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get();
    }
}
