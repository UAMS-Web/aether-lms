<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use UAMSWeb\Aether\Lms\Events\QuizPassed;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;
use UAMSWeb\Aether\Lms\Records\QuizAttempt;

/**
 * Recording a learner's quiz attempts, through the repository.
 *
 * @command  vendor/bin/pest tests/Integration/Records/QuizAttemptRecordsTest.php
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Hold the clock, and record the events instead of dispatching them
    Date::setTestNow('2026-12-24 10:00:00');
    Event::fake([QuizPassed::class]);
    $this->records = new LearnerRecords;
});

afterEach(function (): void {
    // Release the clock
    Date::setTestNow();
});

it('keeps every attempt, with its score and result as stored', function (): void {
    // Attempt the same quiz twice
    $this->records->recordAttempt('user-1', 'quiz-1', 3.5, 58.33, false, false);
    $attempt = $this->records->recordAttempt('user-1', 'quiz-1', 5.25, 87.5, true, false);

    // Expect both rows, the second read back as written
    $stored = QuizAttempt::query()->findOrFail($attempt->id);
    expect(QuizAttempt::query()->count())->toBe(2)
        ->and([$stored->user_id, $stored->quiz_id, $stored->score, $stored->percentage, $stored->passed, $stored->pending_review])
        ->toBe(['user-1', 'quiz-1', 5.25, 87.5, true, false])
        ->and($stored->submitted_at->toDateTimeString())->toBe('2026-12-24 10:00:00');
});

it('rounds the score and percentage to two places and the time to the second, as stored', function (): void {
    // Record an attempt with a repeating percentage, at a moment with microseconds
    Date::setTestNow('2026-12-24 10:00:00.654321');
    $attempt = $this->records->recordAttempt('user-1', 'quiz-1', 3.33333, 66.66666, true, false);

    // Expect the returned attempt, the announced one and the stored one to agree
    $stored = QuizAttempt::query()->findOrFail($attempt->id);
    $values = fn (QuizAttempt $row): array => [$row->score, $row->percentage, $row->submitted_at->format('Y-m-d H:i:s.u')];
    expect($values($attempt))->toBe([3.33, 66.67, '2026-12-24 10:00:00.000000'])
        ->and($values($stored))->toBe($values($attempt));
    Event::assertDispatched(QuizPassed::class, fn (QuizPassed $event): bool => $values($event->attempt) === $values($attempt));
});

it('announces a pass, and nothing for a fail or a pass that waits on review', function (bool $passed, bool $pendingReview, int $events): void {
    // Record one attempt
    $attempt = $this->records->recordAttempt('user-1', 'quiz-1', 4.0, 80.0, $passed, $pendingReview);

    // Expect the event only for a settled pass, carrying the attempt
    Event::assertDispatchedTimes(QuizPassed::class, $events);
    if ($events === 1) {
        Event::assertDispatched(QuizPassed::class, fn (QuizPassed $event): bool => $event->attempt->id === $attempt->id);
    }
})->with([
    'a pass' => [true, false, 1],
    'a pass pending review' => [true, true, 0],
    'a fail' => [false, false, 0],
    'a fail pending review' => [false, true, 0],
]);

it("returns a learner's attempts newest first, for every quiz or one", function (): void {
    // Attempt two quizzes over three days, and one for another learner
    foreach ([['quiz-1', '2026-12-01'], ['quiz-2', '2026-12-03'], ['quiz-1', '2026-12-02']] as [$quiz, $day]) {
        Date::setTestNow("{$day} 09:00:00");
        $this->records->recordAttempt('user-1', $quiz, 1.0, 50.0, false, false);
    }
    $this->records->recordAttempt('user-2', 'quiz-1', 1.0, 50.0, false, false);

    // Expect the learner's own, latest first, overall and for one quiz
    $days = fn (string $userId, ?string $quizId = null): array => $this->records->attempts($userId, $quizId)
        ->map(fn (QuizAttempt $attempt): string => $attempt->quiz_id.' '.$attempt->submitted_at->toDateString())->all();
    expect($days('user-1'))->toBe(['quiz-2 2026-12-03', 'quiz-1 2026-12-02', 'quiz-1 2026-12-01'])
        ->and($days('user-1', 'quiz-1'))->toBe(['quiz-1 2026-12-02', 'quiz-1 2026-12-01']);
});
