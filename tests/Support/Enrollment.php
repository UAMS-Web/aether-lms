<?php

declare(strict_types=1);

use Statamic\Auth\File\User;
use Statamic\Auth\File\UserGroupRepository as FileUserGroups;
use Statamic\Contracts\Auth\UserGroup as UserGroupContract;
use Statamic\Contracts\Auth\UserGroupRepository;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Facades\Stache;
use Statamic\Facades\UserGroup;
use Statamic\Stache\Stores\Store;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * Give an enrollment test its own content directory, holding the three
 * collections with front-end routes, and templates that render an entry's title.
 *
 * @return string The directory, which the test deletes when it is done.
 */
function enrollmentContent(): string
{
    // Give this test its own content directory
    $directory = isolateContent();

    // Render each entry through the fixture templates
    view()->addLocation(__DIR__.'/../Fixtures/views');

    // Create the three collections, each with a route so its entries have pages
    foreach (Structure::COLLECTIONS as $handle => $title) {
        $collection = mustBe(StatamicCollection::class, Collection::make($handle), "collection {$handle}");
        $collection->title($title);
        $collection->routes("/{$handle}/{slug}");
        $collection->template('lms-fixture-entry');
        $collection->layout('lms-fixture-layout');
        $collection->save();
    }

    return $directory;
}

/**
 * Save a course with an access mode, a lesson in it and a topic in that lesson.
 *
 * @param  string  $id  The course id; the lesson and topic are `<id>-lesson` and `<id>-topic`.
 * @param  ?string  $mode  The access mode, or null to save none.
 * @param  bool  $published  Whether the course is published.
 * @return Entry The course.
 */
function enrollmentCourse(string $id, ?string $mode, bool $published = true): Entry
{
    $course = outlineEntry(Structure::COURSES, $id, array_filter(['access_mode' => $mode, 'lessons' => ["{$id}-lesson"]], fn (mixed $value): bool => $value !== null), $published);
    outlineEntry(Structure::LESSONS, "{$id}-lesson", ['course' => $id]);
    outlineEntry(Structure::TOPICS, "{$id}-topic", ['lesson' => "{$id}-lesson"]);

    return $course;
}

/**
 * A front-end user who is not saved anywhere.
 *
 * @param  string  $id  The user id.
 * @param  bool  $super  Whether the user is a super user.
 * @return User The user.
 */
function enrollmentUser(string $id, bool $super = false): User
{
    $user = new User;
    $user->id($id);
    $user->email("{$id}@example.test");
    if ($super) {
        $user->makeSuper();
    }

    return $user;
}

/**
 * Keep a test's user groups and users in its own content directory, and create
 * the groups named.
 *
 * Statamic keeps groups in one file and users in one directory, shared by every
 * parallel worker, so a test that saves either points both at its own directory.
 *
 * @param  string  $directory  The test's content directory, from {@see enrollmentContent()}.
 * @param  string  ...$handles  The groups to create.
 */
function enrollmentGroups(string $directory, string ...$handles): void
{
    // Point the group file and the users store at the test's directory
    mustBe(FileUserGroups::class, app(UserGroupRepository::class), 'the user group repository')->path("{$directory}/groups.yaml");
    mustBe(Store::class, Stache::store('users'), 'the users store')->directory("{$directory}/users");

    // Create each group
    foreach ($handles as $handle) {
        $group = mustBe(UserGroupContract::class, UserGroup::make(), 'a new group');
        $group->handle($handle);
        $group->title($handle);
        $group->save();
    }
}

/**
 * A front-end user saved in the given groups, so a group's member query finds them.
 *
 * @param  string  $id  The user id.
 * @param  string  ...$groups  The groups the user belongs to.
 * @return User The user.
 */
function groupMember(string $id, string ...$groups): User
{
    $user = enrollmentUser($id);
    $user->groups($groups);
    $user->save();

    return $user;
}
