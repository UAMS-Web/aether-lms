<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Tags;

use Statamic\Contracts\Auth\User as UserContract;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\Site;
use Statamic\Facades\User;
use Statamic\Sites\Site as SiteObject;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Lms\Certificates\CertificateDocument;
use UAMSWeb\Aether\Lms\Certificates\CertificateIssuer;
use UAMSWeb\Aether\Lms\Certificates\Certificates;
use UAMSWeb\Aether\Lms\Certificates\DownloadController;
use UAMSWeb\Aether\Lms\Certificates\VerifyController;
use UAMSWeb\Aether\Lms\Enrollment\CourseAccess;
use UAMSWeb\Aether\Lms\Enrollment\EnrollmentGuard;
use UAMSWeb\Aether\Lms\Features;
use UAMSWeb\Aether\Lms\Progress\Progress;
use UAMSWeb\Aether\Lms\Quizzes\QuizTaking;
use UAMSWeb\Aether\Lms\Quizzes\Quizzes;
use UAMSWeb\Aether\Lms\Records\Enrollment;
use UAMSWeb\Aether\Lms\Records\IssuedCertificate;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;
use UAMSWeb\Aether\Lms\Records\QuizAttempt;
use UAMSWeb\Aether\Lms\Structure\CourseOutline;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * `{{ lms_dashboard }}`: the signed-in learner's courses, certificates and recent quiz attempts.
 *
 * Alone it renders the add-on's view; as a pair it gives the same values to the
 * site's own markup. `courses` lists the learner's enrollments in live courses,
 * newest first, each with `course_id`, `course_title`, `course_url`, `percent`,
 * `completed_lessons`, `total_lessons`, `is_complete`, `enrolled_at`,
 * `completed_at`, `next_lesson_title`, `next_lesson_url` and, once a certificate
 * is issued, `certificate_url`. `certificates` lists every certificate issued to
 * the learner, newest first, with `code`, `course_title` (as issued),
 * `completed_at`, `completed_on` (the date as the certificate prints it),
 * `completed_date` (that date as `Y-m-d`), `issued_at`, `download_url` and `verify_url`; `attempts` lists
 * their latest quiz attempts, up to the `attempts` parameter (5 by default), with
 * `quiz_title`, `quiz_url` and `quiz_page_title` (the lesson, topic or course it is taken on), `percentage`, `passed`, `pending_review` and
 * `submitted_at`. `course_count`, `certificates_enabled` and `quizzes_enabled` say
 * what there is to show; `attempts="0"` leaves the quiz section out. Dates are given as dates, for the view to format.
 *
 * It renders nothing for a visitor, or while the dashboard or the course structure
 * is off. Like the progress tags, it completes an enrollment whose lessons are all
 * done, and issues a certificate a completed course has none of. A page that
 * renders it is sent uncacheable, a visitor's page included, since what it shows
 * depends on who asks.
 */
final class LmsDashboard extends Tags
{
    /**
     * The tag's handle.
     *
     * @var string
     */
    protected static $handle = 'lms_dashboard';

    /**
     * How many quiz attempts the dashboard lists when the tag does not say.
     */
    private const int ATTEMPTS = 5;

    /**
     * Render the learner's dashboard.
     *
     * @return string The markup, or an empty string.
     */
    public function index(): string
    {
        // Draw nothing while the dashboard or the courses it lists are off
        if (! Features::enabled(Features::DASHBOARD) || ! Features::enabled(Features::STRUCTURE)) {
            return '';
        }

        // Keep the page out of every cache: a visitor's page must not be served to a learner
        request()->attributes->set(EnrollmentGuard::PER_USER, true);

        // Draw nothing for a visitor
        $user = User::current();
        if (! $user instanceof UserContract) {
            return '';
        }

        // Gather the learner's courses first, since reading them may complete one and issue its certificate
        $userId = CourseAccess::userId($user);
        $courses = $this->courses($user, $userId);
        $limit = $this->params->int('attempts', self::ATTEMPTS);
        $values = [
            'courses' => $courses,
            'course_count' => count($courses),
            'certificates_enabled' => Certificates::enabled(),
            'certificates' => Certificates::enabled() ? self::certificates($userId) : [],
            'quizzes_enabled' => Quizzes::enabled() && (! is_int($limit) || $limit > 0),
            'attempts' => Quizzes::enabled() ? self::attempts($userId, is_int($limit) ? max(0, $limit) : self::ATTEMPTS) : [],
        ];

        // Render the site's own markup for a pair, and the add-on's view otherwise
        if ($this->isPair) {
            return "{$this->parse($values)}";
        }

        $content = response()->view('aether-lms::dashboard', $values)->getContent();

        return is_string($content) ? $content : '';
    }

    /**
     * The learner's enrollments in live courses, newest first, with their progress.
     *
     * A course in progress is left out when the learner may no longer open it, as
     * when the user group that enrolled them no longer holds them; a completed
     * course stays, with its certificate.
     *
     * @param  UserContract  $user  The signed-in learner.
     * @param  string  $userId  The learner's id.
     * @return list<array<string, mixed>> One row per course.
     */
    private function courses(UserContract $user, string $userId): array
    {
        $progress = app(Progress::class);
        $records = app(LearnerRecords::class);
        $rows = [];
        foreach ($records->enrollments($userId) as $enrollment) {
            // Skip a course that is gone or not live where it was written
            $found = Entries::find($enrollment->course_id);
            $origin = CourseOutline::live($found instanceof Entry ? CourseAccess::origin($found) : null, Structure::COURSES);
            if (! $origin instanceof Entry) {
                continue;
            }

            // Leave out a course still in progress that the learner may no longer open, as when they left the group that enrolled them
            if ($enrollment->completed_at === null && ! app(CourseAccess::class)->canView($user, $origin)) {
                continue;
            }

            // Show the course as the current site has it, where it is live there
            $course = self::inCurrentSite($origin);

            // Complete an enrollment the course's lessons no longer hold open, then read it again
            if ($enrollment->completed_at === null) {
                $progress->settle($user, $origin);
                $enrollment = $records->enrollment($userId, $enrollment->course_id) ?? $enrollment;
            }

            $counts = $progress->of($user, $origin);
            $next = $enrollment->completed_at === null ? $this->nextLesson($user, $origin) : null;
            $next = $next instanceof Entry ? (CourseOutline::live(CourseAccess::inSite($next, $course), Structure::LESSONS) ?? $next) : null;
            $certificate = $enrollment->completed_at !== null && Certificates::enabled() ? self::certificateFor($enrollment) : null;
            $rows[] = [
                'course_id' => CourseAccess::entryId($origin),
                'course_title' => $course->value('title'),
                'course_url' => CourseAccess::url($course),
                'percent' => $counts['percent'],
                'completed_lessons' => $counts['completed'],
                'total_lessons' => $counts['total'],
                'is_complete' => $enrollment->completed_at !== null,
                'enrolled_at' => $enrollment->enrolled_at,
                'completed_at' => $enrollment->completed_at,
                'next_lesson_title' => $next?->value('title'),
                'next_lesson_url' => $next instanceof Entry ? CourseAccess::url($next) : null,
                'certificate_url' => $certificate instanceof IssuedCertificate ? route(DownloadController::ROUTE, ['code' => $certificate->code]) : null,
            ];
        }

        return $rows;
    }

    /**
     * The first of a course's lessons the learner has not completed.
     *
     * @param  UserContract  $user  The learner.
     * @param  Entry  $course  The course, as written.
     * @return ?Entry The lesson, as written, or null when every lesson is done or the course has none.
     */
    private function nextLesson(UserContract $user, Entry $course): ?Entry
    {
        $progress = app(Progress::class);
        foreach ($progress->lessons($course) as $lesson) {
            if (! $progress->isComplete($user, $lesson)) {
                return $lesson;
            }
        }

        return null;
    }

    /**
     * An entry's localization in the current site, where it is live there, or the entry as written.
     *
     * @param  Entry  $entry  The entry, as written, or one of its localizations.
     * @return Entry The entry to show.
     */
    private static function inCurrentSite(Entry $entry): Entry
    {
        $origin = CourseAccess::origin($entry);
        $site = Site::current();
        $localized = $site instanceof SiteObject ? $origin->in($site->handle()) : null;
        $collection = $origin->collectionHandle();

        return is_string($collection) ? CourseOutline::live($localized, $collection) ?? $origin : $origin;
    }

    /**
     * The certificate for a completed enrollment, issued now when it has none.
     *
     * @param  Enrollment  $enrollment  A completed enrollment.
     * @return ?IssuedCertificate The certificate, or null when the course gives none.
     */
    private static function certificateFor(Enrollment $enrollment): ?IssuedCertificate
    {
        $issuer = app(CertificateIssuer::class);

        return $issuer->for($enrollment->user_id, $enrollment->course_id) ?? $issuer->issueOrLog($enrollment);
    }

    /**
     * Every certificate issued to the learner, newest first.
     *
     * The title is the one the certificate was issued with, so the list reads as
     * the certificates do.
     *
     * @param  string  $userId  The learner's id.
     * @return list<array<string, mixed>> One row per certificate.
     */
    private static function certificates(string $userId): array
    {
        $rows = [];
        foreach (IssuedCertificate::query()->where('user_id', $userId)->orderByDesc('issued_at')->orderByDesc('id')->get() as $certificate) {
            $rows[] = [
                'code' => $certificate->code,
                'course_title' => $certificate->course_title,
                'completed_at' => $certificate->completed_at,
                'completed_on' => CertificateDocument::date($certificate, CertificateDocument::lang($certificate)),
                'completed_date' => CertificateDocument::completedAt($certificate)->format('Y-m-d'),
                'issued_at' => $certificate->issued_at,
                'download_url' => route(DownloadController::ROUTE, ['code' => $certificate->code]),
                'verify_url' => route(VerifyController::ROUTE, ['code' => $certificate->code]),
            ];
        }

        return $rows;
    }

    /**
     * The learner's latest attempts at quizzes that still exist, newest first.
     *
     * @param  string  $userId  The learner's id.
     * @param  int  $limit  How many to list.
     * @return list<array<string, mixed>> One row per attempt.
     */
    private static function attempts(string $userId, int $limit): array
    {
        $rows = [];
        if ($limit === 0) {
            return $rows;
        }

        // Read the newest first in pages, without the answers, and stop once the list is full
        $attempts = QuizAttempt::query()
            ->select(['id', 'quiz_id', 'percentage', 'passed', 'pending_review', 'submitted_at'])
            ->where('user_id', $userId)
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->lazy(50);
        foreach ($attempts as $attempt) {
            // Skip an attempt at a quiz that is gone or no longer live
            $found = Entries::find($attempt->quiz_id);
            $quiz = $found instanceof Entry ? CourseOutline::live(CourseAccess::origin($found), Quizzes::COLLECTION) : null;
            if (! $quiz instanceof Entry) {
                continue;
            }

            // Link to the page the quiz is taken on
            $owner = QuizTaking::ownerOf($quiz);
            $rows[] = self::attemptRow($attempt, self::inCurrentSite($quiz), $owner instanceof Entry ? self::inCurrentSite($owner) : null);
            if (count($rows) >= $limit) {
                break;
            }
        }

        return $rows;
    }

    /**
     * One quiz attempt's row.
     *
     * @param  QuizAttempt  $attempt  The attempt.
     * @param  Entry  $quiz  The quiz, as the current site has it.
     * @param  ?Entry  $owner  The lesson, topic or course the quiz is taken on, or null when it has none live.
     * @return array<string, mixed> The row.
     */
    private static function attemptRow(QuizAttempt $attempt, Entry $quiz, ?Entry $owner): array
    {
        return [
            'quiz_title' => $quiz->value('title'),
            'quiz_url' => $owner instanceof Entry ? CourseAccess::url($owner) : null,
            'quiz_page_title' => $owner?->value('title'),
            'percentage' => $attempt->percentage,
            'passed' => $attempt->passed,
            'pending_review' => $attempt->pending_review,
            'submitted_at' => $attempt->submitted_at,
        ];
    }
}
