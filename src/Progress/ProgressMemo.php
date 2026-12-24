<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Progress;

use Closure;
use Illuminate\Http\Request;
use Statamic\Entries\Entry;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;
use WeakReference;

/**
 * What {@see Progress} has already worked out during one request: each course's
 * lessons, the live quizzes by the entry that owns them, and each learner's
 * completed entries.
 *
 * A page carrying a completion tag for every lesson of a course asks the same
 * questions once per tag, and each answer costs entry lookups or a query, so
 * the first answer is kept for the rest of the request. The memo starts again
 * for each new request, forgets the course content whenever an entry is saved
 * or deleted (it listens for both), and forgets a learner's completions when
 * {@see LearnerRecords::completeLesson()} writes one,
 * the only place a completion is written.
 */
final class ProgressMemo
{
    /**
     * The request the memo belongs to, held weakly so it never outlives it.
     *
     * @var ?WeakReference<Request>
     */
    private ?WeakReference $request = null;

    /**
     * Each course's lessons, by course id.
     *
     * @var array<string, list<Entry>>
     */
    private array $lessons = [];

    /**
     * The live quizzes by owner id, or null until they are first indexed.
     *
     * @var ?array<string, list<Entry>>
     */
    private ?array $quizzes = null;

    /**
     * Each learner's completed entry ids, by user id, as keys.
     *
     * @var array<string, array<string, true>>
     */
    private array $completed = [];

    /**
     * A course's lessons, worked out once per request.
     *
     * @param  string  $courseId  The course id, as written.
     * @param  Closure(): list<Entry>  $resolve  Works out the lessons.
     * @return list<Entry> The lessons.
     */
    public function lessons(string $courseId, Closure $resolve): array
    {
        $this->forRequest();

        return $this->lessons[$courseId] ??= $resolve();
    }

    /**
     * The live quizzes by the id of the entry that owns them, indexed once per request.
     *
     * @param  Closure(): array<string, list<Entry>>  $resolve  Indexes the quizzes.
     * @return array<string, list<Entry>> The quizzes, by owner id.
     */
    public function quizzes(Closure $resolve): array
    {
        $this->forRequest();

        return $this->quizzes ??= $resolve();
    }

    /**
     * Whether a learner has completed an entry, reading their completions once per request.
     *
     * @param  string  $userId  The user id.
     * @param  string  $entryId  The entry id, as written.
     * @param  Closure(): list<string>  $resolve  Reads the ids the learner has completed.
     * @return bool True when the learner has completed the entry.
     */
    public function hasCompleted(string $userId, string $entryId, Closure $resolve): bool
    {
        $this->forRequest();
        $this->completed[$userId] ??= array_fill_keys($resolve(), true);

        return isset($this->completed[$userId][$entryId]);
    }

    /**
     * Forget a learner's completions, after one is written.
     *
     * @param  string  $userId  The user id.
     */
    public function forgetCompletions(string $userId): void
    {
        unset($this->completed[$userId]);
    }

    /**
     * Forget the course content, after an entry is saved or deleted.
     */
    public function handle(): void
    {
        $this->lessons = [];
        $this->quizzes = null;
    }

    /**
     * Start again when the request has changed since the memo was last read.
     */
    private function forRequest(): void
    {
        $request = request();
        if ($this->request?->get() !== $request) {
            $this->request = WeakReference::create($request);
            $this->lessons = [];
            $this->quizzes = null;
            $this->completed = [];
        }
    }
}
