<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Reporting;

use Generator;
use Illuminate\Support\Collection;
use Statamic\Auth\User as StatamicUser;
use Statamic\Contracts\Auth\User;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\User as Users;
use UAMSWeb\Aether\Lms\Enrollment\CourseAccess;
use UAMSWeb\Aether\Lms\Features;
use UAMSWeb\Aether\Lms\Progress\Progress;
use UAMSWeb\Aether\Lms\Quizzes\QuizTaking;
use UAMSWeb\Aether\Lms\Quizzes\Quizzes;
use UAMSWeb\Aether\Lms\Records\Completion;
use UAMSWeb\Aether\Lms\Records\Enrollment;
use UAMSWeb\Aether\Lms\Records\QuizAttempt;
use UAMSWeb\Aether\Lms\Structure\CourseOutline;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * Staff reporting: who is enrolled in a course, how far they have got and how
 * they scored, and the quiz attempts that wait for a person's mark.
 *
 * Read in the Control Panel by a user with the `view lms reports` permission,
 * while the `reporting` and `structure` switches are on. A report is built a
 * chunk of enrollments at a time, so a course with thousands of learners is
 * exported without holding them all in memory.
 */
final readonly class Reports
{
    /**
     * The permission that opens the reports.
     */
    public const string PERMISSION = 'view lms reports';

    /**
     * How many enrollments one read takes.
     */
    public const int CHUNK = 500;

    /**
     * The report's columns, as the export heads them.
     */
    public const array COLUMNS = ['Learner', 'Email', 'Enrolled', 'Progress (%)', 'Best quiz (%)', 'Completed'];

    /**
     * The characters a spreadsheet reads as the start of a formula.
     */
    private const array FORMULA_STARTS = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * @param  Progress  $progress  The progress service, for a course's lessons.
     * @param  QuizTaking  $quizzes  The quiz service, for a quiz's course.
     */
    public function __construct(private Progress $progress, private QuizTaking $quizzes) {}

    /**
     * Whether the reports are switched on.
     *
     * @return bool True while the `reporting` and `structure` switches are on.
     */
    public static function enabled(): bool
    {
        return Features::enabled(Features::REPORTING) && Features::enabled(Features::STRUCTURE);
    }

    /**
     * Whether a user may open the reports.
     *
     * @param  ?User  $user  The signed-in user, or null.
     * @return bool True for a super user and a user with the permission.
     */
    public static function allows(?User $user): bool
    {
        return $user instanceof User && ($user->isSuper() || $user->hasPermission(self::PERMISSION));
    }

    /**
     * The live courses, by title, for the course filter.
     *
     * @return list<Entry> The courses, as written.
     */
    public function courses(): array
    {
        $courses = [];
        foreach (Entries::whereCollection(Structure::COURSES)->all() as $entry) {
            $course = CourseOutline::live($entry, Structure::COURSES);
            if ($course instanceof Entry && ! $course->hasOrigin()) {
                $courses[] = $course;
            }
        }

        usort($courses, fn (Entry $a, Entry $b): int => strcasecmp(self::title($a), self::title($b)));

        return $courses;
    }

    /**
     * A live course by id.
     *
     * @param  mixed  $id  The id the filter sent.
     * @return ?Entry The course, as written, or null when the id names no live course.
     */
    public function course(mixed $id): ?Entry
    {
        $entry = is_string($id) && $id !== '' ? Entries::find($id) : null;
        $course = CourseOutline::live($entry, Structure::COURSES);

        return $course instanceof Entry ? CourseAccess::origin($course) : null;
    }

    /**
     * Every row of a course's report, a chunk of enrollments at a time, oldest enrollment first.
     *
     * @param  Entry  $course  The course, as written.
     * @return Generator<int, array{learner: string, email: string, enrolled_at: string, progress: float, best_quiz: ?float, completed_at: ?string}> The rows.
     */
    public function rows(Entry $course): Generator
    {
        $lessonIds = array_map(CourseAccess::entryId(...), $this->progress->lessons($course));
        $quizIds = $this->quizIds($course);
        $courseId = CourseAccess::entryId($course);

        // Read the enrollments a chunk at a time, by id, so no more than one chunk is held
        $after = 0;
        do {
            $chunk = Enrollment::query()->where('course_id', $courseId)->where('id', '>', $after)->orderBy('id')->limit(self::CHUNK)->get();
            yield from $this->summarize($chunk, $lessonIds, $quizIds);
            $last = $chunk->last();
            $after = $last instanceof Enrollment ? $last->id : $after;
        } while ($chunk->count() === self::CHUNK);
    }

    /**
     * One page of a course's report, oldest enrollment first.
     *
     * @param  Entry  $course  The course, as written.
     * @param  int  $page  The page, from 1.
     * @param  int  $perPage  The rows a page holds.
     * @return array{rows: list<array{learner: string, email: string, enrolled_at: string, progress: float, best_quiz: ?float, completed_at: ?string}>, total: int} The page's rows and how many learners the course has.
     */
    public function page(Entry $course, int $page, int $perPage): array
    {
        $courseId = CourseAccess::entryId($course);
        $enrollments = Enrollment::query()->where('course_id', $courseId)->orderBy('id')->forPage(max(1, $page), $perPage)->get();

        return [
            'rows' => iterator_to_array($this->summarize($enrollments, array_map(CourseAccess::entryId(...), $this->progress->lessons($course)), $this->quizIds($course)), false),
            'total' => Enrollment::query()->where('course_id', $courseId)->count(),
        ];
    }

    /**
     * Write a course's report as CSV, a chunk at a time.
     *
     * @param  Entry  $course  The course, as written.
     * @param  resource  $stream  Where to write it.
     */
    public function writeCsv(Entry $course, $stream): void
    {
        fputcsv($stream, self::COLUMNS, ',', '"', '');
        foreach ($this->rows($course) as $row) {
            fputcsv($stream, array_map(self::cell(...), array_values($row)), ',', '"', '');
        }
    }

    /**
     * A value made safe for a spreadsheet: text that starts like a formula gets a leading apostrophe, so it is read as text.
     *
     * @param  mixed  $value  The value.
     * @return string The cell.
     */
    public static function cell(mixed $value): string
    {
        $text = match (true) {
            $value === null => '',
            is_float($value) => rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.'),
            is_scalar($value) => (string) $value,
            default => '',
        };

        return $text !== '' && in_array($text[0], self::FORMULA_STARTS, true) ? "'".$text : $text;
    }

    /**
     * The quiz attempts waiting for a person's mark, oldest first.
     *
     * @return list<array{attempt: QuizAttempt, quiz: ?Entry, learner: string, email: string}> Each attempt with its quiz, and its learner's name (or id) and email.
     */
    public function pendingReviews(): array
    {
        $attempts = QuizAttempt::query()->where('pending_review', true)->orderBy('submitted_at')->orderBy('id')->get();
        $users = self::users($attempts->pluck('user_id')->all());

        $reviews = [];
        foreach ($attempts as $attempt) {
            $person = self::person($users[$attempt->user_id] ?? null, $attempt->user_id);
            $reviews[] = ['attempt' => $attempt, 'quiz' => QuizTaking::quiz($attempt->quiz_id)] + $person;
        }

        return $reviews;
    }

    /**
     * Whether a mark passes a quiz: it meets the quiz's pass threshold, as a scored attempt must.
     *
     * @param  ?Entry  $quiz  The quiz, or null when it is gone.
     * @param  float  $percentage  The mark.
     * @return bool True when the quiz sets a threshold and the mark meets it.
     */
    public static function passes(?Entry $quiz, float $percentage): bool
    {
        $threshold = $quiz instanceof Entry ? $quiz->value('pass_percent') : null;

        return is_numeric($threshold) && $percentage >= (float) $threshold;
    }

    /**
     * Summarize a chunk of enrollments.
     *
     * @param  Collection<int, Enrollment>  $enrollments  The enrollments.
     * @param  list<string>  $lessonIds  The course's lesson ids.
     * @param  list<string>  $quizIds  The course's quiz ids.
     * @return Generator<int, array{learner: string, email: string, enrolled_at: string, progress: float, best_quiz: ?float, completed_at: ?string}> The rows.
     */
    private function summarize(Collection $enrollments, array $lessonIds, array $quizIds): Generator
    {
        $userIds = $enrollments->pluck('user_id')->filter(fn (mixed $id): bool => is_string($id))->unique()->values()->all();

        // Read the chunk's completions, best scores and users in one query each
        $completed = $lessonIds === [] || $userIds === [] ? [] : Completion::query()
            ->whereIn('user_id', $userIds)->whereIn('entry_id', $lessonIds)
            ->selectRaw('user_id, count(distinct entry_id) as lessons')->groupBy('user_id')
            ->pluck('lessons', 'user_id')->all();
        $best = $quizIds === [] || $userIds === [] ? [] : QuizAttempt::query()
            ->whereIn('user_id', $userIds)->whereIn('quiz_id', $quizIds)->where('pending_review', false)
            ->selectRaw('user_id, max(percentage) as best')->groupBy('user_id')
            ->pluck('best', 'user_id')->all();
        $users = self::users($userIds);

        foreach ($enrollments as $enrollment) {
            $person = self::person($users[$enrollment->user_id] ?? null, $enrollment->user_id);
            $lessons = is_numeric($completed[$enrollment->user_id] ?? null) ? (int) $completed[$enrollment->user_id] : 0;
            yield [
                'learner' => $person['learner'],
                'email' => $person['email'],
                'enrolled_at' => $enrollment->enrolled_at->format('Y-m-d'),
                'progress' => $lessonIds === [] ? 0.0 : round($lessons / count($lessonIds) * 100, 2),
                'best_quiz' => is_numeric($best[$enrollment->user_id] ?? null) ? round((float) $best[$enrollment->user_id], 2) : null,
                'completed_at' => $enrollment->completed_at?->format('Y-m-d'),
            ];
        }
    }

    /**
     * The ids of a course's live quizzes: those on the course and on its lessons and topics.
     *
     * @param  Entry  $course  The course, as written.
     * @return list<string> The quiz ids.
     */
    private function quizIds(Entry $course): array
    {
        if (! Quizzes::enabled()) {
            return [];
        }

        $ids = [];
        $courseId = CourseAccess::entryId($course);
        foreach (Entries::whereCollection(Quizzes::COLLECTION)->all() as $quiz) {
            if ($quiz instanceof Entry && CourseOutline::live($quiz, Quizzes::COLLECTION) instanceof Entry) {
                $owner = $this->quizzes->courseOf($quiz);
                if ($owner instanceof Entry && CourseAccess::entryId(CourseAccess::origin($owner)) === $courseId) {
                    $ids[QuizTaking::id($quiz)] = true;
                }
            }
        }

        return array_map(strval(...), array_keys($ids));
    }

    /**
     * Users by id.
     *
     * @param  array<mixed>  $ids  The ids.
     * @return array<string, User> The users found.
     */
    private static function users(array $ids): array
    {
        $users = [];
        foreach (array_unique(array_filter($ids, is_string(...))) as $id) {
            $user = Users::find($id);
            if ($user instanceof User) {
                $users[$id] = $user;
            }
        }

        return $users;
    }

    /**
     * An entry's title.
     *
     * @param  Entry  $entry  The entry.
     * @return string The title, or its id.
     */
    public static function title(Entry $entry): string
    {
        $title = $entry->value('title');

        return is_string($title) && $title !== '' ? $title : CourseAccess::entryId($entry);
    }

    /**
     * A learner's name and email, as a report shows them.
     *
     * @param  ?User  $user  The user, or null when the account is gone.
     * @param  string  $userId  The id the record holds.
     * @return array{learner: string, email: string} The user's name, or the id when there is no name, and their email, or nothing.
     */
    private static function person(?User $user, string $userId): array
    {
        $name = $user instanceof StatamicUser ? $user->name() : null;
        $email = $user?->email();

        return [
            'learner' => is_string($name) && $name !== '' ? $name : $userId,
            'email' => is_string($email) ? $email : '',
        ];
    }
}
