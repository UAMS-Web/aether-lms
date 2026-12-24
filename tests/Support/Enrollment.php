<?php

declare(strict_types=1);

use Statamic\Auth\File\User;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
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
