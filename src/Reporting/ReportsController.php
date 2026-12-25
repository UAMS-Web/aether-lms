<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Reporting;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use LogicException;
use Statamic\Entries\Entry;
use Statamic\Facades\User;
use Statamic\Http\Controllers\CP\CpController;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UAMSWeb\Aether\Lms\Enrollment\CourseAccess;
use UAMSWeb\Aether\Lms\Quizzes\QuizTaking;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;
use UAMSWeb\Aether\Lms\Records\QuizAttempt;

/**
 * The Control Panel's LMS reports: a course's learners, their export, and the
 * quiz attempts waiting for a person's mark.
 *
 * Every action answers 404 while reporting is off and 403 to a user without
 * the `view lms reports` permission.
 */
final class ReportsController extends CpController
{
    /**
     * The route names, under Statamic's `statamic.cp.` prefix.
     */
    public const string INDEX = 'aether-lms.reports.index';

    public const string EXPORT = 'aether-lms.reports.export';

    public const string REVIEWS = 'aether-lms.reports.reviews';

    public const string MARK = 'aether-lms.reports.mark';

    /**
     * The rows a page of the report holds.
     */
    public const int PER_PAGE = 50;

    /**
     * Show a course's report, or the course filter alone until one is chosen.
     *
     * @param  Request  $request  The request, with `course` and `page`.
     * @param  Reports  $reports  The reports.
     * @return Response The page.
     */
    public function index(Request $request, Reports $reports): Response
    {
        self::guard();

        // Read the chosen course and the page of its learners
        $course = $reports->course($request->query('course'));
        $requested = $request->query('page');
        $page = is_numeric($requested) ? max(1, (int) $requested) : 1;
        $report = $course instanceof Entry ? $reports->page($course, $page, self::PER_PAGE) : ['rows' => [], 'total' => 0];

        return response()->view('aether-lms::cp.reports', [
            'title' => 'LMS reports',
            'courses' => array_map(fn (Entry $entry): array => ['id' => CourseAccess::entryId($entry), 'title' => Reports::title($entry)], $reports->courses()),
            'course_id' => $course instanceof Entry ? CourseAccess::entryId($course) : null,
            'course_title' => $course instanceof Entry ? Reports::title($course) : null,
            'rows' => $report['rows'],
            'total' => $report['total'],
            'page' => $page,
            'pages' => max(1, (int) ceil($report['total'] / self::PER_PAGE)),
            'export_url' => $course instanceof Entry ? self::url(self::EXPORT, ['course' => CourseAccess::entryId($course)]) : null,
            'reviews_url' => self::url(self::REVIEWS),
            'index_url' => self::url(self::INDEX),
        ]);
    }

    /**
     * Stream a course's report as CSV.
     *
     * @param  Request  $request  The request, with `course`.
     * @param  Reports  $reports  The reports.
     * @return StreamedResponse The download.
     */
    public function export(Request $request, Reports $reports): StreamedResponse
    {
        self::guard();

        // Refuse an id that names no live course
        $course = $reports->course($request->query('course'));
        abort_if(! $course instanceof Entry, 404);

        $name = 'lms-report-'.preg_replace('/[^A-Za-z0-9]+/', '-', CourseAccess::entryId($course)).'.csv';

        return response()->streamDownload(function () use ($reports, $course): void {
            $stream = fopen('php://output', 'w');
            if ($stream !== false) {
                $reports->writeCsv($course, $stream);
                fclose($stream);
            }
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * List the quiz attempts waiting for a person's mark.
     *
     * @param  Reports  $reports  The reports.
     * @return Response The page.
     */
    public function reviews(Reports $reports): Response
    {
        self::guard();

        $reviews = [];
        foreach ($reports->pendingReviews() as $review) {
            $quiz = $review['quiz'];
            $reviews[] = [
                'id' => $review['attempt']->id,
                'learner' => $review['learner'],
                'email' => $review['email'],
                'quiz_title' => $quiz !== null ? Reports::title($quiz) : $review['attempt']->quiz_id,
                'pass_percent' => $quiz?->value('pass_percent'),
                'percentage' => $review['attempt']->percentage,
                'submitted_at' => $review['attempt']->submitted_at->format('Y-m-d H:i'),
                'answers' => self::answers($review['attempt']->answers),
                'mark_url' => self::url(self::MARK, ['attempt' => $review['attempt']->id]),
            ];
        }

        return response()->view('aether-lms::cp.reviews', [
            'title' => 'Quiz attempts to review',
            'reviews' => $reviews,
            'index_url' => self::url(self::INDEX),
        ]);
    }

    /**
     * Record a person's mark on an attempt pending review, completing its lesson or topic on a pass.
     *
     * @param  Request  $request  The request, with `percentage` from 0 to 100.
     * @param  int  $attempt  The attempt id.
     * @param  LearnerRecords  $records  The learner records.
     * @return RedirectResponse Back to the review list; 404 when the attempt is missing or no longer pending, including when another mark lands first.
     */
    public function mark(Request $request, int $attempt, LearnerRecords $records): RedirectResponse
    {
        self::guard();

        // Find the attempt, which must still wait for a mark
        $found = QuizAttempt::query()->find($attempt);
        abort_unless($found instanceof QuizAttempt && $found->pending_review, 404);

        // Read the mark, from 0 to 100
        $validated = $request->validate(['percentage' => ['required', 'numeric', 'min:0', 'max:100']]);
        $percentage = is_numeric($validated['percentage'] ?? null) ? (float) $validated['percentage'] : 0.0;

        // Record it, passing on the quiz's own threshold
        $quiz = QuizTaking::quiz($found->quiz_id);
        $reviewer = User::current();
        try {
            $records->markAttempt($found, $percentage, Reports::passes($quiz, $percentage), $reviewer !== null ? CourseAccess::userId($reviewer) : '');
        } catch (LogicException) {
            // Another mark landed since the attempt was read: answer as for any attempt no longer pending
            abort(404);
        }

        return redirect()->to(self::url(self::REVIEWS))->with('success', 'Mark recorded.');
    }

    /**
     * A Control Panel address.
     *
     * @param  string  $route  The route name, under `statamic.cp.`.
     * @param  array<string, mixed>  $parameters  The route parameters.
     * @return string The address.
     */
    private static function url(string $route, array $parameters = []): string
    {
        $url = cp_route($route, $parameters);

        return is_string($url) ? $url : '';
    }

    /**
     * Answer 404 while reporting is off, and 403 to a user without the permission.
     */
    private static function guard(): void
    {
        abort_unless(Reports::enabled(), 404);
        abort_unless(Reports::allows(User::current()), 403);
    }

    /**
     * An attempt's answers, each as text.
     *
     * @param  ?array<string, mixed>  $answers  The answers, keyed by question.
     * @return array<array-key, string> The answers as text.
     */
    private static function answers(?array $answers): array
    {
        $text = [];
        foreach ($answers ?? [] as $question => $answer) {
            $text[$question] = is_array($answer) ? implode(', ', array_filter($answer, is_scalar(...))) : (is_scalar($answer) ? (string) $answer : '');
        }

        return $text;
    }
}
