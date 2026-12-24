<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Testing\PendingCommand;
use Illuminate\Validation\ValidationException;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Fields\Blueprint as StatamicBlueprint;
use Statamic\Fields\BlueprintRepository;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Statamic\Fields\Validator;
use UAMSWeb\Aether\Lms\Certificates\Certificates;
use UAMSWeb\Aether\Lms\Features;
use UAMSWeb\Aether\Lms\Quizzes\Quizzes;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * The course, lesson and topic collections: the blueprints the add-on serves, what
 * they reject, and the command that creates the collections.
 *
 * @command  vendor/bin/pest tests/Integration/Structure/StructureTest.php
 */
beforeEach(function (): void {
    // Give this test its own content directory
    $this->contentDirectory = isolateContent();
});

afterEach(function (): void {
    // Remove what the test wrote
    File::deleteDirectory($this->contentDirectory);
});

/**
 * A collection made in memory, as the Control Panel reads one.
 *
 * @param  string  $collection  The collection handle.
 * @return StatamicCollection The collection.
 */
function structureCollection(string $collection): StatamicCollection
{
    return mustBe(StatamicCollection::class, Collection::make($collection), "collection {$collection}");
}

/**
 * The blueprint a collection offers its entries, read the way the Control Panel reads it.
 *
 * @param  string  $collection  The collection handle.
 * @param  string  $handle  The blueprint handle.
 * @return StatamicBlueprint The blueprint, failing the test when the collection does not offer it.
 */
function servedBlueprint(string $collection, string $handle): StatamicBlueprint
{
    return mustBe(StatamicBlueprint::class, structureCollection($collection)->entryBlueprint($handle), "blueprint {$collection}.{$handle}");
}

/**
 * The configuration of one field of a served blueprint.
 *
 * @param  string  $collection  The collection handle.
 * @param  string  $handle  The blueprint handle.
 * @param  string  $field  The field handle.
 * @return Field The field, failing the test when the blueprint does not hold it.
 */
function servedField(string $collection, string $handle, string $field): Field
{
    return mustBe(Field::class, servedBlueprint($collection, $handle)->field($field), "field {$collection}.{$handle}.{$field}");
}

/**
 * Validate values against a served blueprint and return the field errors.
 *
 * @param  string  $blueprint  The blueprint, as `<collection>.<blueprint>`.
 * @param  array<string, mixed>  $values  The submitted values.
 * @return array<string, list<string>> The validation errors by field, empty when the values pass.
 */
function structureErrors(string $blueprint, array $values): array
{
    // Run the blueprint's own validation
    try {
        [$collection, $handle] = explode('.', $blueprint, 2);
        $fields = mustBe(Fields::class, servedBlueprint($collection, $handle)->fields()->addValues($values), 'fields');
        mustBe(Validator::class, $fields->validator(), 'validator')->validate();
    } catch (ValidationException $validationException) {
        /** @var array<string, list<string>> */
        return $validationException->errors();
    }

    return [];
}

it('serves a blueprint for each collection from the add-on', function (string $collection, string $blueprint, array $fields): void {
    // Read the blueprint the collection offers
    $found = servedBlueprint($collection, $blueprint);

    // Expect it the collection's only blueprint, with its fields and the slug Statamic adds
    $offered = mustBe(Illuminate\Support\Collection::class, structureCollection($collection)->entryBlueprints(), 'offered blueprints')
        ->map(fn (mixed $offer): ?string => mustBe(StatamicBlueprint::class, $offer, 'offered blueprint')->handle());
    expect($offered->values()->all())->toBe([$blueprint])
        ->and($found->fields()->all()->keys()->all())->toBe($fields);
})->with([
    'course' => [Structure::COURSES, 'course', ['title', 'access_mode', 'groups', 'linear_progression', 'summary', 'lessons', 'slug']],
    'lesson' => [Structure::LESSONS, 'lesson', ['title', 'course', 'topics', 'page_builder', 'slug']],
    'topic' => [Structure::TOPICS, 'topic', ['title', 'lesson', 'page_builder', 'slug']],
]);

it('builds lesson and topic bodies with the page builder field', function (string $collection, string $blueprint): void {
    // Read the body field's type
    $type = servedField($collection, $blueprint, 'page_builder')->type();

    // Expect the page builder's own fieldtype
    expect($type)->toBe('aether_page_builder');
})->with([
    'lesson' => [Structure::LESSONS, 'lesson'],
    'topic' => [Structure::TOPICS, 'topic'],
]);

it('orders lessons and topics with entries fields limited to their collections', function (): void {
    // Read the reference fields' configuration
    $lessons = servedField(Structure::COURSES, 'course', 'lessons')->config();
    $course = servedField(Structure::LESSONS, 'lesson', 'course')->config();
    $topics = servedField(Structure::LESSONS, 'lesson', 'topics')->config();
    $lesson = servedField(Structure::TOPICS, 'topic', 'lesson')->config();

    // Expect each to reference the right collection, and a lesson or topic to belong to one parent
    expect($lessons)->toMatchArray(['type' => 'entries', 'collections' => [Structure::LESSONS]])
        ->and($topics)->toMatchArray(['type' => 'entries', 'collections' => [Structure::TOPICS]])
        ->and($course)->toMatchArray(['type' => 'entries', 'collections' => [Structure::COURSES], 'max_items' => 1])
        ->and($lesson)->toMatchArray(['type' => 'entries', 'collections' => [Structure::LESSONS], 'max_items' => 1]);
});

it('rejects a lesson with no course', function (): void {
    // Validate a lesson that names no course
    $errors = structureErrors('lms_lessons.lesson', ['title' => 'Orphan']);

    // Expect the course field rejected
    expect($errors)->toHaveKey('course');
});

it('rejects a topic with no lesson', function (): void {
    // Validate a topic that names no lesson
    $errors = structureErrors('lms_topics.topic', ['title' => 'Orphan']);

    // Expect the lesson field rejected
    expect($errors)->toHaveKey('lesson');
});

it('accepts a lesson with a course and a topic with a lesson', function (): void {
    // Validate both with their parent set
    $lesson = structureErrors('lms_lessons.lesson', ['title' => 'Lesson', 'course' => ['course-1']]);
    $topic = structureErrors('lms_topics.topic', ['title' => 'Topic', 'lesson' => ['lesson-1']]);

    // Expect neither rejected
    expect($lesson)->toBe([])->and($topic)->toBe([]);
});

it('accepts each course access mode', function (string $mode): void {
    // Validate a course with the mode
    $errors = structureErrors('lms_courses.course', ['title' => 'Course', 'access_mode' => $mode]);

    // Expect it accepted
    expect($errors)->toBe([]);
})->with(Structure::ACCESS_MODES);

it('rejects any other course access mode', function (mixed $mode): void {
    // Validate a course with a mode outside the three
    $errors = structureErrors('lms_courses.course', ['title' => 'Course', 'access_mode' => $mode]);

    // Expect the access mode rejected
    expect($errors)->toHaveKey('access_mode');
})->with(['paid', 'Open', '', null]);

it('rejects a course that lists a lesson twice', function (): void {
    // Validate a course listing one lesson twice
    $errors = structureErrors('lms_courses.course', ['title' => 'Course', 'access_mode' => 'open', 'lessons' => ['a', 'b', 'a']]);

    // Expect the lessons rejected, saying why
    expect($errors)->toHaveKey('lessons')
        ->and(mustBeArray($errors['lessons'] ?? null, 'the lessons errors'))->toContain('A course can list each lesson only once.');
});

it('accepts a course whose lessons are each listed once, or none', function (array $lessons): void {
    // Validate a course with distinct lessons
    $errors = structureErrors('lms_courses.course', ['title' => 'Course', 'access_mode' => 'open', 'lessons' => $lessons]);

    // Expect it accepted
    expect($errors)->toBe([]);
})->with([
    'three lessons' => [['a', 'b', 'c']],
    'no lessons' => [[]],
]);

it('offers exactly the three access modes, open by default', function (): void {
    // Read the access mode field's configuration
    $config = servedField(Structure::COURSES, 'course', 'access_mode')->config();

    // Expect the three modes in order, with open the default
    expect(array_keys(mustBeArray($config['options'] ?? null, 'access mode options')))->toBe(Structure::ACCESS_MODES)
        ->and($config['default'] ?? null)->toBe('open');
});

it('serves no blueprint when the structure feature is off', function (): void {
    // Start from an empty blueprint repository with the feature off
    Blueprint::swap(new BlueprintRepository);
    config()->set('aether-lms.features.'.Features::STRUCTURE, false);

    // Register the blueprints
    $registered = Structure::registerBlueprints();

    // Expect nothing registered
    expect($registered)->toBeFalse()
        ->and(Blueprint::getAdditionalNamespaces()->all())->toBe([]);
});

it('serves each collection namespace when the structure feature is on', function (): void {
    // Start from an empty blueprint repository
    Blueprint::swap(new BlueprintRepository);

    // Register the blueprints
    $registered = Structure::registerBlueprints();

    // Expect one namespace per collection, each pointing at its directory
    expect($registered)->toBeTrue()
        ->and(Blueprint::getAdditionalNamespaces()->all())->toBe([
            'collections.lms_courses' => Structure::blueprintPath(Structure::COURSES),
            'collections.lms_lessons' => Structure::blueprintPath(Structure::LESSONS),
            'collections.lms_topics' => Structure::blueprintPath(Structure::TOPICS),
        ]);
});

it('creates the five collections, and leaves them alone on a second run', function (): void {
    // Run the command on an empty content directory, then again
    mustBe(PendingCommand::class, $this->artisan('aether-lms:install-collections'), 'install command')
        ->expectsOutput('Created: lms_courses')
        ->expectsOutput('Created: lms_lessons')
        ->expectsOutput('Created: lms_topics')
        ->expectsOutput('Created: lms_quizzes')
        ->expectsOutput('Created: lms_certificates')
        ->assertExitCode(0);
    mustBe(PendingCommand::class, $this->artisan('aether-lms:install-collections'), 'install command')
        ->expectsOutput('Exists: lms_courses')
        ->expectsOutput('Exists: lms_lessons')
        ->expectsOutput('Exists: lms_topics')
        ->expectsOutput('Exists: lms_quizzes')
        ->expectsOutput('Exists: lms_certificates')
        ->assertExitCode(0);

    // Expect each collection saved with its title
    foreach (Structure::COLLECTIONS + [Quizzes::COLLECTION => Quizzes::TITLE, Certificates::COLLECTION => Certificates::TITLE] as $handle => $title) {
        expect(Collection::findByHandle($handle)?->title())->toBe($title, $handle)
            ->and(File::exists($this->contentDirectory."/collections/{$handle}.yaml"))->toBeTrue($handle);
    }

    // Expect the course, lesson and topic collections to render the add-on's templates, and the others Statamic's default
    expect(Collection::findByHandle(Structure::COURSES)?->template())->toBe('aether-lms::course')
        ->and(Collection::findByHandle(Structure::LESSONS)?->template())->toBe('aether-lms::lesson')
        ->and(Collection::findByHandle(Structure::TOPICS)?->template())->toBe('aether-lms::topic')
        ->and(Collection::findByHandle(Quizzes::COLLECTION)?->template())->toBe('default')
        ->and(Collection::findByHandle(Certificates::COLLECTION)?->template())->toBe('default');
});

it('leaves out the quiz collection when the quizzes feature is off', function (): void {
    // Switch quizzes off
    config()->set('aether-lms.features.'.Features::QUIZZES, false);

    // Run the command
    mustBe(PendingCommand::class, $this->artisan('aether-lms:install-collections'), 'install command')->assertExitCode(0);

    // Expect the structure collections and the certificates only
    expect(Collection::handles()->sort()->values()->all())->toBe(['lms_certificates', 'lms_courses', 'lms_lessons', 'lms_topics']);
});

it('leaves out the certificate collection when the certificates feature is off', function (): void {
    // Switch certificates off
    config()->set('aether-lms.features.'.Features::CERTIFICATES, false);

    // Run the command
    mustBe(PendingCommand::class, $this->artisan('aether-lms:install-collections'), 'install command')->assertExitCode(0);

    // Expect the structure collections and the quizzes only
    expect(Collection::handles()->sort()->values()->all())->toBe(['lms_courses', 'lms_lessons', 'lms_quizzes', 'lms_topics']);
});

it('keeps an existing collection as the site configured it', function (): void {
    // Save a courses collection with the site's own title
    $courses = structureCollection(Structure::COURSES);
    $courses->title('Training');
    $courses->save();

    // Run the command
    mustBe(PendingCommand::class, $this->artisan('aether-lms:install-collections'), 'install command')->assertExitCode(0);

    // Expect the title unchanged
    expect(Collection::findByHandle(Structure::COURSES)?->title())->toBe('Training');
});

it('creates no collection when the structure feature is off', function (): void {
    // Switch the feature off
    config()->set('aether-lms.features.'.Features::STRUCTURE, false);

    // Run the command
    mustBe(PendingCommand::class, $this->artisan('aether-lms:install-collections'), 'install command')->assertExitCode(1);

    // Expect no collection created
    expect(Collection::handles()->all())->toBe([]);
});
