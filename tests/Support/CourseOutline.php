<?php

declare(strict_types=1);

use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as Entries;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * Give a course outline test its own content directory, holding the three
 * collections.
 *
 * @return string The directory, which the test deletes when it is done.
 */
function outlineContent(): string
{
    // Give this test its own content directory
    $directory = isolateContent();

    // Create the three collections
    foreach (Structure::COLLECTIONS as $handle => $title) {
        $collection = mustBe(StatamicCollection::class, Collection::make($handle), "collection {$handle}");
        $collection->title($title);
        $collection->save();
    }

    return $directory;
}

/**
 * Save an entry in a collection.
 *
 * @param  string  $collection  The collection handle.
 * @param  string  $id  The entry id, also its slug.
 * @param  array<string, mixed>  $data  The entry's field values.
 * @param  bool  $published  Whether the entry is published.
 * @return Entry The saved entry.
 */
function outlineEntry(string $collection, string $id, array $data = [], bool $published = true): Entry
{
    $entry = mustBe(Entry::class, Entries::make(), 'entry');
    $entry->collection($collection);
    $entry->id($id);
    $entry->slug($id);
    $entry->published($published);
    $entry->data(['title' => $id] + $data);
    $entry->save();

    return $entry;
}

/**
 * Save a course listing lessons in order, and those lessons naming it.
 *
 * @param  list<string>  $lessons  The lesson ids, in course order.
 * @param  list<string>  $unpublished  The lesson ids to save unpublished.
 * @return array<string, Entry> The lessons by id.
 */
function outlineCourse(array $lessons, array $unpublished = []): array
{
    outlineEntry(Structure::COURSES, 'course', ['lessons' => $lessons]);

    $saved = [];
    foreach ($lessons as $id) {
        $saved[$id] = outlineEntry(Structure::LESSONS, $id, ['course' => 'course'], ! in_array($id, $unpublished, true));
    }

    return $saved;
}

/**
 * The id of an entry, or null.
 *
 * @param  ?Entry  $entry  The entry.
 * @return ?string Its id.
 */
function outlineId(?Entry $entry): ?string
{
    return $entry instanceof Entry ? mustBeString($entry->id(), 'entry id') : null;
}

/**
 * Make a collection dated, keeping entries dated on one side of today private.
 *
 * @param  string  $handle  The collection handle.
 * @param  bool  $hideFuture  True to keep future-dated entries private, false to keep past-dated ones private.
 */
function outlineDated(string $handle, bool $hideFuture): void
{
    $collection = mustBe(StatamicCollection::class, Collection::findByHandle($handle), "collection {$handle}");
    $collection->dated(true);
    $collection->futureDateBehavior($hideFuture ? 'private' : 'public');
    $collection->pastDateBehavior($hideFuture ? 'public' : 'private');
    $collection->save();
}

/**
 * Save a published entry in a dated collection with the given date.
 *
 * @param  string  $collection  The collection handle.
 * @param  string  $id  The entry id, also its slug.
 * @param  array<string, mixed>  $data  The entry's field values.
 * @param  string  $date  The entry's date.
 * @return Entry The saved entry.
 */
function outlineDatedEntry(string $collection, string $id, array $data, string $date): Entry
{
    $entry = mustBe(Entry::class, Entries::make(), 'entry');
    $entry->collection($collection);
    $entry->id($id);
    $entry->slug($id);
    $entry->published(true);
    $entry->date($date);
    $entry->data(['title' => $id] + $data);
    $entry->save();

    return $entry;
}
