<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\PendingCommand;
use Statamic\Contracts\Auth\UserGroup as UserGroupContract;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\User;
use Statamic\Facades\UserGroup;
use UAMSWeb\Aether\Lms\Enrollment\CourseAccess;
use UAMSWeb\Aether\Lms\Events\CourseCompleted;
use UAMSWeb\Aether\Lms\Events\LearnerEnrolled;
use UAMSWeb\Aether\Lms\Quizzes\Quizzes;
use UAMSWeb\Aether\Lms\Records\Completion;
use UAMSWeb\Aether\Lms\Records\Enrollment;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * A course enrolls every member of the user groups it names: a member opens its
 * lessons without enrolling, their enrollment is recorded when they first do,
 * leaving the group ends their access while their progress stays, and a command
 * fills in the enrollments of members who have not opened a lesson.
 *
 * @command  vendor/bin/pest tests/Integration/Enrollment/GroupEnrollmentTest.php
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Give the test its content, with a closed and a free course enrolling the cohort, and a closed one enrolling nobody
    $this->directory = enrollmentContent();
    enrollmentGroups($this->directory, 'cohort', 'staff-group');
    foreach (['closed' => 'closed', 'free' => 'free', 'other' => 'closed', 'open' => 'open'] as $id => $mode) {
        enrollmentCourse($id, $mode);
    }
    foreach (['closed', 'free', 'open'] as $id) {
        $course = mustBe(Entry::class, Entries::find($id), $id);
        $course->set('groups', ['cohort']);
        $course->save();
    }
});

afterEach(function (): void {
    // Remove the test's content
    (new Filesystem)->deleteDirectory($this->directory);
});

/**
 * The enrollment rows, as `user:course:by_group`, in a fixed order.
 *
 * @return array<int, string> The rows.
 */
function groupRows(): array
{
    return Enrollment::query()->orderBy('user_id')->orderBy('course_id')->get()
        ->map(fn (Enrollment $row): string => "{$row->user_id}:{$row->course_id}:".($row->by_group ? 'group' : 'own'))
        ->values()->all();
}

it('lets a group member open a closed course and records their enrollment once', function (): void {
    Event::fake([LearnerEnrolled::class]);
    $this->actingAs(groupMember('member', 'cohort'));

    // A member opens the closed course's lesson and topic with no row of their own
    expect(groupRows())->toBe([]);
    $this->get('/lms_lessons/closed-lesson')->assertOk()->assertSee('Lesson content: closed-lesson');
    $this->get('/lms_topics/closed-topic')->assertOk();

    // One row is written, marked as coming from the group, and announced once
    expect(groupRows())->toBe(['member:closed:group']);
    Event::assertDispatchedTimes(LearnerEnrolled::class, 1);

    // A course whose groups the member is not in stays closed to them
    $this->get('/lms_lessons/other-lesson')->assertForbidden();
});

it('shows a group member as enrolled on a free course without a row', function (): void {
    $this->actingAs(groupMember('member', 'cohort'));

    // The course page says the member is enrolled and offers no enroll button
    $this->get('/lms_courses/free')->assertOk();
    expect(app(CourseAccess::class)->isEnrolled(User::current(), mustBe(Entry::class, Entries::find('free'), 'free')))->toBeTrue()
        ->and(groupRows())->toBe([]);
});

it("ends a removed member's access to a closed course and keeps their progress", function (): void {
    $member = groupMember('member', 'cohort');
    $this->actingAs($member);
    $this->get('/lms_lessons/closed-lesson')->assertOk();
    (new LearnerRecords)->completeLesson('member', 'closed-lesson');

    // Remove the member from the group
    $member->groups([]);
    $member->save();

    // The lesson is refused, and the enrollment and the completion stay
    $this->get('/lms_lessons/closed-lesson')->assertForbidden();
    expect(groupRows())->toBe(['member:closed:group'])
        ->and(Completion::query()->where('user_id', 'member')->pluck('entry_id')->all())->toBe(['closed-lesson']);

    // Adding them back opens it again, on the same row
    $member->groups(['cohort']);
    $member->save();
    $this->get('/lms_lessons/closed-lesson')->assertOk();
    expect(groupRows())->toBe(['member:closed:group']);
});

it('ends access when the course drops the group, or the group is deleted', function (string $how): void {
    $this->actingAs(groupMember('member', 'cohort'));
    $this->get('/lms_lessons/closed-lesson')->assertOk();

    if ($how === 'course') {
        $course = mustBe(Entry::class, Entries::find('closed'), 'closed');
        $course->set('groups', []);
        $course->save();
    } else {
        mustBe(UserGroupContract::class, UserGroup::find('cohort'), 'cohort')->delete();
    }

    $this->get('/lms_lessons/closed-lesson')->assertForbidden();
})->with(['the course drops it' => ['course'], 'the group is deleted' => ['group']]);

it('keeps a self-enrollment when the learner leaves the group', function (): void {
    $member = groupMember('member', 'cohort');
    $this->actingAs($member);

    // The member opens the free course through the group, then enrolls themselves
    $this->get('/lms_lessons/free-lesson')->assertOk();
    expect(groupRows())->toBe(['member:free:group']);
    (new LearnerRecords)->enroll('member', 'free');
    expect(groupRows())->toBe(['member:free:own']);

    // Leaving the group no longer matters
    $member->groups([]);
    $member->save();
    $this->get('/lms_lessons/free-lesson')->assertOk();
});

it('leaves an earlier own enrollment as it is when the learner is also in the group', function (): void {
    (new LearnerRecords)->enroll('member', 'closed');
    $this->actingAs(groupMember('member', 'cohort'));

    $this->get('/lms_lessons/closed-lesson')->assertOk();
    expect(groupRows())->toBe(['member:closed:own']);
});

it('ignores the groups while the groups feature is off', function (): void {
    config()->set('aether-lms.features.groups', false);
    $this->actingAs(groupMember('member', 'cohort'));

    $this->get('/lms_lessons/closed-lesson')->assertForbidden();
    expect(groupRows())->toBe([]);
});

it("fills in every member's enrollment once, and writes nothing the second time", function (): void {
    groupMember('ann', 'cohort');
    groupMember('bob', 'cohort', 'staff-group');
    groupMember('cy', 'staff-group');
    (new LearnerRecords)->enroll('ann', 'free');
    $other = mustBe(Entry::class, Entries::find('other'), 'other');
    $other->set('groups', ['staff-group', 'missing']);
    $other->save();

    // The first run writes every missing row and reports the count
    mustBe(PendingCommand::class, $this->artisan('aether-lms:enroll-groups'), 'the command')
        ->expectsOutput('closed: 2 written.')
        ->expectsOutput('free: 1 written.')
        ->expectsOutput('Skipped open: an open course enrolls nobody.')
        ->expectsOutput('Skipped group missing on other: no such group.')
        ->expectsOutput('other: 2 written.')
        ->expectsOutput('Wrote 5 enrollments.')
        ->assertSuccessful();
    expect(groupRows())->toBe([
        'ann:closed:group', 'ann:free:own',
        'bob:closed:group', 'bob:free:group', 'bob:other:group',
        'cy:other:group',
    ]);

    // The second run writes nothing
    mustBe(PendingCommand::class, $this->artisan('aether-lms:enroll-groups'), 'the command')
        ->expectsOutput('closed: 0 written.')
        ->expectsOutput('Wrote 0 enrollments.')
        ->assertSuccessful();
    expect(groupRows())->toHaveCount(6);
});

it('fills in one course when asked', function (): void {
    groupMember('ann', 'cohort');

    mustBe(PendingCommand::class, $this->artisan('aether-lms:enroll-groups', ['--course' => 'closed']), 'the command')
        ->expectsOutput('closed: 1 written.')
        ->expectsOutput('Wrote 1 enrollment.')
        ->assertSuccessful();
    expect(groupRows())->toBe(['ann:closed:group']);
});

it('refuses a course that is not live, and runs with a feature off', function (array $config, array $options, string $error): void {
    foreach ($config as $key => $value) {
        config()->set($key, $value);
    }
    outlineEntry(Structure::COURSES, 'draft', ['access_mode' => 'closed', 'groups' => ['cohort']], false);

    mustBe(PendingCommand::class, $this->artisan('aether-lms:enroll-groups', $options), 'the command')->expectsOutput($error)->assertFailed();
    expect(groupRows())->toBe([]);
})->with([
    'a draft course' => [[], ['--course' => 'draft'], 'No live course has the id draft.'],
    'a missing course' => [[], ['--course' => 'nope'], 'No live course has the id nope.'],
    'groups off' => [['aether-lms.features.groups' => false], [], 'The groups feature is off (aether-lms.features.groups), so no enrollment was written.'],
    'enrollment off' => [['aether-lms.features.enrollment' => false], [], 'The enrollment feature is off (aether-lms.features.enrollment), so no enrollment was written.'],
]);

it('reads a course naming one group as a single handle', function (): void {
    $course = mustBe(Entry::class, Entries::find('other'), 'other');
    $course->set('groups', 'staff-group');
    $course->save();
    $this->actingAs(groupMember('member', 'staff-group'));

    $this->get('/lms_lessons/other-lesson')->assertOk();
    expect(groupRows())->toBe(['member:other:group']);
});

it('records no enrollment for staff who open a group course without being members', function (): void {
    $this->actingAs(enrollmentUser('admin', true));

    $this->get('/lms_lessons/closed-lesson')->assertOk();
    expect(groupRows())->toBe([]);
});

it("completes a group member's course from the completion route without a lesson page", function (): void {
    Event::fake([CourseCompleted::class]);
    $this->actingAs(groupMember('member', 'cohort'));

    // Complete the only lesson without opening it
    $this->from('/lms_courses/closed')->post('/!/aether-lms/complete/closed-lesson')->assertRedirect('/lms_courses/closed');

    // The enrollment is written through the group and completed with the course
    expect(groupRows())->toBe(['member:closed:group'])
        ->and(Enrollment::query()->where('user_id', 'member')->value('completed_at'))->not->toBeNull();
    Event::assertDispatchedTimes(CourseCompleted::class, 1);
});

it("completes a group member's course from a passed quiz without a lesson page", function (): void {
    Event::fake([CourseCompleted::class]);
    mustBe(StatamicCollection::class, Collection::make(Quizzes::COLLECTION), 'quiz collection')->save();
    outlineEntry(Quizzes::COLLECTION, 'check', ['title' => 'Check', 'owner' => 'closed-lesson', 'pass_percent' => 80, 'questions' => [
        ['id' => 'q1', 'type' => 'choice', 'enabled' => true, 'question' => 'Pick', 'question_fieldtype' => 'radio', 'weighted_score_query' => false, 'options' => [
            ['id' => 'a', 'is_correct' => true, 'label' => 'Right'],
            ['id' => 'b', 'is_correct' => false, 'label' => 'Wrong'],
        ]],
    ]]);
    $this->actingAs(groupMember('member', 'cohort'));

    // Pass the lesson's quiz from the course page
    $this->from('/lms_courses/closed')->post('/!/aether-lms/quiz/check', ['q1' => 'Right'])->assertRedirect('/lms_courses/closed');

    expect(groupRows())->toBe(['member:closed:group'])
        ->and(Enrollment::query()->where('user_id', 'member')->value('completed_at'))->not->toBeNull();
    Event::assertDispatchedTimes(CourseCompleted::class, 1);
});
