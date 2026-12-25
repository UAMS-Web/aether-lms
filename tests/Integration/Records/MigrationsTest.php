<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The learner record migrations run forward and back on the connection the suite
 * is given: SQLite by default, and MySQL and PostgreSQL in their CI jobs.
 *
 * @command  vendor/bin/pest tests/Integration/Records/MigrationsTest.php
 */
uses(RefreshDatabase::class);

/**
 * The column names of a table, sorted.
 *
 * @param  string  $table  The table name.
 * @return list<string> Its columns.
 */
function recordColumns(string $table): array
{
    $columns = array_map(fn (array $column): string => mustBeString($column['name'], 'column name'), Schema::getColumns($table));
    sort($columns);

    return $columns;
}

/**
 * The unique indexes of a table, each as its columns in index order.
 *
 * @param  string  $table  The table name.
 * @return list<list<string>> Its unique indexes, the primary key left out.
 */
function recordUniqueIndexes(string $table): array
{
    $unique = [];
    foreach (Schema::getIndexes($table) as $index) {
        if ($index['unique'] && ! $index['primary']) {
            $unique[] = array_map(fn (mixed $column): string => mustBeString($column, 'index column'), $index['columns']);
        }
    }

    return $unique;
}

it('runs on the database the environment names', function (): void {
    // Expect the driver the CI job set, or SQLite when none is set, so a job cannot pass on the wrong database
    $named = getenv('DB_CONNECTION');
    expect(DB::connection()->getDriverName())->toBe(is_string($named) && $named !== '' ? $named : 'sqlite');
});

it('creates the three tables with their columns', function (): void {
    // Expect each table, as the migrations ran it for this test
    expect(recordColumns('lms_enrollments'))->toBe(['by_group', 'completed_at', 'course_id', 'enrolled_at', 'id', 'user_id'])
        ->and(recordColumns('lms_progress'))->toBe(['completed_at', 'entry_id', 'id', 'user_id'])
        ->and(recordColumns('lms_quiz_attempts'))->toBe(['answers', 'id', 'passed', 'pending_review', 'percentage', 'quiz_id', 'reviewed_at', 'reviewed_by', 'score', 'submitted_at', 'user_id']);
});

it('makes an enrollment unique per learner and course, and a completion unique per learner and entry', function (): void {
    // Expect one unique pair on each of the two tables, and none on the attempts
    expect(recordUniqueIndexes('lms_enrollments'))->toBe([['user_id', 'course_id']])
        ->and(recordUniqueIndexes('lms_progress'))->toBe([['user_id', 'entry_id']])
        ->and(recordUniqueIndexes('lms_quiz_attempts'))->toBe([]);
});

it('drops the three tables when rolled back, and creates them again', function (): void {
    // Roll back the add-on's migrations
    Artisan::call('migrate:rollback', ['--path' => dirname(__DIR__, 3).'/database/migrations', '--realpath' => true]);
    $afterRollback = array_map(Schema::hasTable(...), ['lms_enrollments', 'lms_progress', 'lms_quiz_attempts']);

    // Run them forward again
    Artisan::call('migrate', ['--path' => dirname(__DIR__, 3).'/database/migrations', '--realpath' => true]);
    $afterMigrate = array_map(Schema::hasTable(...), ['lms_enrollments', 'lms_progress', 'lms_quiz_attempts']);

    // Expect the tables gone, then back
    expect($afterRollback)->toBe([false, false, false])
        ->and($afterMigrate)->toBe([true, true, true]);
});
