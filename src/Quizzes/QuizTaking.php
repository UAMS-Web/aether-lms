<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Quizzes;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Statamic\Contracts\Auth\User;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use UAMSWeb\Aether\Lms\Enrollment\CourseAccess;
use UAMSWeb\Aether\Lms\Events\QuizPassed;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;
use UAMSWeb\Aether\Lms\Records\QuizAttempt;
use UAMSWeb\Aether\Lms\Structure\CourseOutline;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * Decides who may take a quiz, and scores and records each attempt.
 *
 * A quiz is taken by a signed-in user who may view its course: an enrolled
 * user, staff, or anyone on an open course ({@see CourseAccess::canView()}). The
 * course is the quiz's owner when that is a course, and the owner's course when
 * it is a lesson or topic; the owner and the course must be live. Every attempt
 * counts towards the quiz's attempt limit, pending ones included.
 *
 * An attempt at a quiz with a free-text question is recorded as pending review
 * and not passed, whatever its choice questions scored, so it neither counts as
 * a pass nor announces {@see QuizPassed}; the review
 * that settles it is reporting's (#15).
 */
final readonly class QuizTaking
{
    /**
     * Why a user may not take a quiz: they are a visitor.
     */
    public const string SIGN_IN = 'sign-in';

    /**
     * Why a user may not take a quiz: they may not view its course.
     */
    public const string NOT_ENROLLED = 'not-enrolled';

    /**
     * Why a user may not take a quiz: they have used every attempt.
     */
    public const string LIMIT_REACHED = 'limit-reached';

    /**
     * Why a submission was not taken: another by the same user held the quiz too long.
     */
    public const string BUSY = 'busy';

    /**
     * @param  CourseAccess  $access  Decides who may view a course.
     * @param  LearnerRecords  $records  Reads and records attempts.
     * @param  QuizScoring  $scoring  Scores a set of answers.
     */
    public function __construct(
        private CourseAccess $access,
        private LearnerRecords $records,
        private QuizScoring $scoring,
    ) {}

    /**
     * A live quiz entry.
     *
     * @param  mixed  $id  The quiz entry id.
     * @return ?Entry The quiz, or null when quizzes are off or the id names no live quiz.
     */
    public static function quiz(mixed $id): ?Entry
    {
        if (! Quizzes::enabled() || ! is_string($id) && ! is_int($id)) {
            return null;
        }

        return CourseOutline::live(Entries::find((string) $id), Quizzes::COLLECTION);
    }

    /**
     * The live course a quiz belongs to.
     *
     * @param  Entry  $quiz  The quiz entry.
     * @return ?Entry The course, or null when the owner, or its course, is missing or not live.
     */
    public function courseOf(Entry $quiz): ?Entry
    {
        // Find the owner, live in its own collection
        $id = CourseOutline::ids(CourseAccess::origin($quiz)->value('owner'))[0] ?? null;
        $owner = $id === null ? null : Entries::find($id);
        $owner = $owner instanceof Entry ? CourseAccess::origin($owner) : null;

        $collection = $owner?->collectionHandle();
        if (! is_string($collection)) {
            return null;
        }

        $owner = CourseOutline::live($owner, $collection);
        if (! $owner instanceof Entry) {
            return null;
        }

        // A course owns the quiz itself, and a lesson or topic through its course; anything else owns none
        return $collection === Structure::COURSES ? $owner : $this->access->courseFor($owner);
    }

    /**
     * Where a user stands with a quiz.
     *
     * @param  Entry  $quiz  The quiz entry.
     * @param  ?User  $user  The signed-in user, or null for a visitor.
     * @return array{refusal: ?string, attempts_used: int, attempt_limit: ?int, attempts_remaining: ?int} Why they may not submit (null when they may), and their attempts.
     */
    public function standing(Entry $quiz, ?User $user): array
    {
        $limit = self::attemptLimit($quiz);
        $used = $user instanceof User ? $this->records->attempts(CourseAccess::userId($user), self::id($quiz))->count() : 0;
        $remaining = $limit === null ? null : max($limit - $used, 0);

        $course = $this->courseOf($quiz);
        $refusal = match (true) {
            ! $user instanceof User => self::SIGN_IN,
            ! $course instanceof Entry || ! $this->access->canView($user, $course) => self::NOT_ENROLLED,
            $remaining === 0 => self::LIMIT_REACHED,
            default => null,
        };

        return ['refusal' => $refusal, 'attempts_used' => $used, 'attempt_limit' => $limit, 'attempts_remaining' => $remaining];
    }

    /**
     * Score a user's answers and record the attempt, unless they may not submit.
     *
     * The standing is read again inside a lock on the user and quiz, so two
     * submissions sent together cannot both take the last attempt.
     *
     * The lock is the site's cache store's, so it holds across requests only on a
     * store every web worker shares and that supports locks (`file` on one server,
     * `redis`, `database`); the per-process `array` store keeps no limit between
     * concurrent requests. A submission that cannot take the lock in five seconds
     * is refused as {@see self::BUSY}.
     *
     * @param  Entry  $quiz  The quiz entry.
     * @param  User  $user  The signed-in user.
     * @param  array<string, mixed>  $answers  The answers, keyed by question.
     * @return array{refusal: ?string, attempt: ?QuizAttempt, score: ?QuizScore} The refusal, or the attempt recorded and its score.
     */
    public function submit(Entry $quiz, User $user, array $answers): array
    {
        $userId = CourseAccess::userId($user);
        $quizId = self::id($quiz);

        // Hold the user's lock on the quiz, waiting up to five seconds for a submission already in progress
        $lock = Cache::lock('aether-lms:quiz-attempt:'.sha1($userId.'|'.$quizId), 10);
        try {
            $lock->block(5);
        } catch (LockTimeoutException) {
            return ['refusal' => self::BUSY, 'attempt' => null, 'score' => null];
        }

        try {
            // Refuse a user who may not submit
            $refusal = $this->standing($quiz, $user)['refusal'];
            if ($refusal !== null) {
                return ['refusal' => $refusal, 'attempt' => null, 'score' => null];
            }

            // Score the answers and record the attempt; a pending one is not a pass until reviewed
            $score = $this->scoring->score($quiz, $answers);
            $attempt = $this->records->recordAttempt(
                $userId,
                $quizId,
                $score->score,
                $score->percent,
                $score->passed && ! $score->pendingReview,
                $score->pendingReview,
                $answers,
            );

            return ['refusal' => null, 'attempt' => $attempt, 'score' => $score];
        } finally {
            $lock->release();
        }
    }

    /**
     * The id attempts are recorded under: the quiz as written, whichever site it is taken in.
     *
     * @param  Entry  $quiz  The quiz entry, or a localization of it.
     * @return string The origin quiz's id.
     */
    public static function id(Entry $quiz): string
    {
        return CourseAccess::entryId(CourseAccess::origin($quiz));
    }

    /**
     * A quiz's attempt limit.
     *
     * @param  Entry  $quiz  The quiz entry.
     * @return ?int The limit, or null for none.
     */
    private static function attemptLimit(Entry $quiz): ?int
    {
        $limit = CourseAccess::origin($quiz)->value('attempt_limit');

        return is_numeric($limit) && (int) $limit >= 1 ? (int) $limit : null;
    }
}
