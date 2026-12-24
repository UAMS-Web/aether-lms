<?php

declare(strict_types=1);

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use UAMSWeb\Aether\Lms\Events\LessonCompleted;
use UAMSWeb\Aether\Lms\Records\Completion;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;

/**
 * Recording a learner's completed lessons and topics, through the repository.
 *
 * @command  vendor/bin/pest tests/Integration/Records/CompletionRecordsTest.php
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Hold the clock, and record the events instead of dispatching them
    Date::setTestNow('2026-12-24 10:00:00');
    Event::fake([LessonCompleted::class]);
    $this->records = new LearnerRecords;
});

afterEach(function (): void {
    // Release the clock
    Date::setTestNow();
});

it('records a completed lesson once, however often it is asked, and announces it once', function (): void {
    // Complete the same lesson twice, a minute apart
    $first = $this->records->completeLesson('user-1', 'lesson-1');
    Date::setTestNow('2026-12-24 10:01:00');
    $second = $this->records->completeLesson('user-1', 'lesson-1');

    // Expect one row, keeping the first date, and one event carrying it
    expect(Completion::query()->count())->toBe(1)
        ->and($second->id)->toBe($first->id)
        ->and($second->completed_at->toDateTimeString())->toBe('2026-12-24 10:00:00')
        ->and($this->records->hasCompleted('user-1', 'lesson-1'))->toBeTrue()
        ->and($this->records->hasCompleted('user-2', 'lesson-1'))->toBeFalse()
        ->and($this->records->hasCompleted('user-1', 'lesson-2'))->toBeFalse();
    Event::assertDispatchedTimes(LessonCompleted::class, 1);
    Event::assertDispatched(LessonCompleted::class, fn (LessonCompleted $event): bool => $event->completion->id === $first->id);
});

it('keeps completions of other learners and entries apart', function (): void {
    // Complete two entries for one learner, and one for another
    $this->records->completeLesson('user-1', 'lesson-1');
    $this->records->completeLesson('user-1', 'topic-1');
    $this->records->completeLesson('user-2', 'lesson-1');

    // Expect three rows and three events
    expect(Completion::query()->count())->toBe(3);
    Event::assertDispatchedTimes(LessonCompleted::class, 3);
});

it('refuses a second completion row for the same learner and entry at the database', function (): void {
    // Insert the same pair twice, past the repository
    $row = ['user_id' => 'user-1', 'entry_id' => 'lesson-1', 'completed_at' => Date::now()];
    Completion::query()->insert($row);

    // Expect the unique constraint to refuse the second
    expect(fn () => Completion::query()->insert($row))->toThrow(UniqueConstraintViolationException::class);
});

it("returns a learner's completions newest first", function (): void {
    // Complete three entries on three days, and one for another learner
    foreach (['lesson-a' => '2026-12-01', 'lesson-c' => '2026-12-03', 'lesson-b' => '2026-12-02'] as $entry => $day) {
        Date::setTestNow("{$day} 09:00:00");
        $this->records->completeLesson('user-1', $entry);
    }
    $this->records->completeLesson('user-2', 'lesson-a');

    // Expect the learner's own, latest first
    expect($this->records->completions('user-1')->pluck('entry_id')->all())->toBe(['lesson-c', 'lesson-b', 'lesson-a']);
});
