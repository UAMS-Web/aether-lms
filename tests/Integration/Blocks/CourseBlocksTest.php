<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use Statamic\Facades\Antlers;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Fieldset;
use Statamic\Fields\Field;
use Statamic\Fields\Fieldtype;
use Statamic\Fields\Values;
use Statamic\Query\Builder as QueryBuilder;
use UAMSWeb\Aether\Lms\Blocks\CourseBlocks;
use UAMSWeb\Aether\Lms\Enrollment\EnrollmentGuard;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;
use UAMSWeb\Aether\Lms\Structure\Structure;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;

/**
 * The course list and course progress blocks: their registration with the page builder,
 * the `blocks` switch, and what each draws.
 *
 * @command  vendor/bin/pest tests/Integration/Blocks/CourseBlocksTest.php
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Give the test its content: one course of each access mode, and a draft free course
    $this->directory = enrollmentContent();
    foreach (['open', 'free', 'closed'] as $mode) {
        enrollmentCourse($mode, $mode);
    }
    enrollmentCourse('draft', 'free', published: false);
});

afterEach(function (): void {
    // Remove the test's content
    (new Filesystem)->deleteDirectory($this->directory);
});

/**
 * Render a template through Antlers, trusted as a site's own template is.
 *
 * @param  string  $template  The template.
 * @param  array<string, mixed>  $context  The variables around it.
 * @return string The output.
 */
function renderBlocksTemplate(string $template, array $context = []): string
{
    return (string) Antlers::parse($template, $context, trusted: true);
}

/**
 * Render a block's view as a page builder loop does, through the `partial` tag.
 *
 * @param  string  $handle  The block's handle.
 * @param  array<string, mixed>  $values  The block's values.
 * @return string The output.
 */
function renderBlock(string $handle, array $values): string
{
    return renderBlocksTemplate('{{ partial src="page_builder/'.$handle.'" }}', $values);
}

/**
 * A page builder registry filled as the add-on's provider fills it, under the current config.
 *
 * @return BlockRegistry The registry, also bound in the container so the page builder field reads it.
 */
function freshBlockRegistry(): BlockRegistry
{
    $registry = new BlockRegistry;
    CourseBlocks::register($registry);
    app()->instance(BlockRegistry::class, $registry);

    return $registry;
}

/**
 * The block handles the page builder field offers in its picker.
 *
 * @return list<string> The handles, across every group.
 */
function pickerHandles(): array
{
    $fieldtype = mustBe(Fieldtype::class, new Field('page_builder', ['type' => 'aether_page_builder'])->fieldtype(), 'the page builder fieldtype');
    $groups = mustBeArray($fieldtype->config('sets'), 'the page builder sets');

    return array_merge(...array_map(fn (mixed $group): array => array_keys(mustBeArray(mustBeArray($group, 'a set group')['sets'] ?? [], 'a group sets')), array_values($groups)));
}

it('offers both blocks in the page builder picker, each with its fieldset', function (): void {
    // Fill a registry as the provider would on a site whose course collection exists, and read the picker
    freshBlockRegistry();
    $handles = pickerHandles();

    // Expect both blocks, and fieldsets that define the fields their views read
    expect($handles)->toContain(CourseBlocks::COURSE_LIST, CourseBlocks::COURSE_PROGRESS);
    $list = mustExist(Fieldset::find('aether-lms::'.CourseBlocks::COURSE_LIST), 'the course list fieldset');
    $progress = mustExist(Fieldset::find('aether-lms::'.CourseBlocks::COURSE_PROGRESS), 'the course progress fieldset');
    expect($list->fields()->all()->keys()->all())->toContain('block_heading', 'access_modes', 'limit')
        ->and($progress->fields()->all()->keys()->all())->toContain('block_heading', 'course');
});

it('leaves both blocks out of the picker while the blocks or structure feature is off', function (string $feature): void {
    // Turn the feature off and fill a registry as the provider would
    config()->set("aether-lms.features.{$feature}", false);
    freshBlockRegistry();

    // Expect neither block in the picker
    expect(pickerHandles())->not->toContain(CourseBlocks::COURSE_LIST)
        ->and(pickerHandles())->not->toContain(CourseBlocks::COURSE_PROGRESS);
})->with(['blocks', 'structure']);

it('leaves both blocks out of the picker until the course collection exists, so a page builder form still opens', function (): void {
    // Remove the course collection, as on a site that has not run `aether-lms:install-collections`, and fill a registry as the provider would
    mustExist(Collection::findByHandle(Structure::COURSES), 'the course collection')->delete();

    // Forget the collection handles this request has read, as a new request on such a site starts without them
    Blink::forget('collection-handles');
    freshBlockRegistry();
    $fieldtype = mustBe(Fieldtype::class, new Field('page_builder', ['type' => 'aether_page_builder'])->fieldtype(), 'the page builder fieldtype');

    // Expect neither block in the picker, and the new-entry form's preload to succeed
    expect(pickerHandles())->not->toContain(CourseBlocks::COURSE_LIST)
        ->and(pickerHandles())->not->toContain(CourseBlocks::COURSE_PROGRESS)
        ->and($fieldtype->preload())->toBeArray();
});

it('keeps a page that stored the blocks working after the blocks switch goes off', function (): void {
    // Turn the blocks off, and read a stored page builder value holding both blocks
    config()->set('aether-lms.features.blocks', false);
    freshBlockRegistry();
    $stored = [
        ['id' => 'a', 'type' => CourseBlocks::COURSE_LIST, 'block_heading' => 'Courses'],
        ['id' => 'b', 'type' => CourseBlocks::COURSE_PROGRESS, 'block_heading' => 'Progress', 'course' => 'free'],
    ];
    $fieldtype = mustBe(Fieldtype::class, new Field('page_builder', ['type' => 'aether_page_builder'])->fieldtype(), 'the page builder fieldtype');

    // Prepare it for the Control Panel and for a template, and render each block's view
    $editor = $fieldtype->preProcess($stored);
    $augmented = $fieldtype->augment($stored);
    $this->actingAs(enrollmentUser('learner'));
    $list = renderBlock(CourseBlocks::COURSE_LIST, ['block_heading' => 'Courses']);
    $progress = renderBlock(CourseBlocks::COURSE_PROGRESS, ['block_heading' => 'Progress', 'course' => enrollmentCourse('free', 'free')]);

    // Expect no error, and both views to draw nothing
    expect($editor)->toBeArray()->toHaveCount(2)
        ->and($augmented)->toHaveCount(2)
        ->and(trim($list))->toBe('')
        ->and(trim($progress))->toBe('');
});

it('lists the published courses by title, with no draft', function (): void {
    // Title the open course so title order differs from id order, and render the list for a visitor
    $open = enrollmentCourse('open', 'open');
    $open->set('title', 'Anatomy');
    $open->save();

    $html = renderBlocksTemplate('{{ lms_course_list }}{{ total }}:{{ courses }}{{ id }},{{ /courses }}{{ /lms_course_list }}');

    // Expect the three published courses in title order, and no draft
    expect($html)->toBe('3:open,closed,free,');
});

it('lists only the courses of the access modes asked for, up to the limit', function (string $template, string $expected): void {
    // Render the course list
    $html = renderBlocksTemplate($template, ['modes' => ['free', 'open'], 'none' => []]);

    // Expect the matching courses
    expect($html)->toBe($expected);
})->with([
    'one mode' => ['{{ lms_course_list access_mode="free" }}{{ courses }}{{ id }},{{ /courses }}{{ /lms_course_list }}', 'free,'],
    'modes separated by a bar' => ['{{ lms_course_list access_mode="open|closed" }}{{ courses }}{{ id }},{{ /courses }}{{ /lms_course_list }}', 'closed,open,'],
    'a list, as the checkboxes field gives' => ['{{ lms_course_list :access_mode="modes" }}{{ courses }}{{ id }},{{ /courses }}{{ /lms_course_list }}', 'free,open,'],
    'no boxes ticked' => ['{{ lms_course_list :access_mode="none" }}{{ courses }}{{ id }},{{ /courses }}{{ /lms_course_list }}', 'closed,free,open,'],
    'an unknown mode alone' => ['{{ lms_course_list access_mode="paid" }}{{ courses }}{{ id }},{{ /courses }}{{ /lms_course_list }}', 'closed,free,open,'],
    'modes with spaces around the bar' => ['{{ lms_course_list access_mode="free | open" }}{{ courses }}{{ id }},{{ /courses }}{{ /lms_course_list }}', 'free,open,'],
    'a limit' => ['{{ lms_course_list limit="2" }}{{ courses }}{{ id }},{{ /courses }}{{ /lms_course_list }}', 'closed,free,'],
]);

it('draws nothing when no course matches', function (): void {
    // See the open course listed, then unpublish it
    expect(renderBlocksTemplate('{{ lms_course_list access_mode="open" limit="1" }}x{{ /lms_course_list }}'))->toBe('x');
    enrollmentCourse('open', 'open', published: false);

    // Expect nothing drawn
    expect(renderBlocksTemplate('{{ lms_course_list access_mode="open" }}x{{ /lms_course_list }}'))->toBe('');
});

it('gives each course the link its user calls for', function (?string $user, array $enrolled, string $expected): void {
    // Enroll the user, sign them in, and render each course's action
    foreach ($enrolled as $course) {
        (new LearnerRecords)->enroll('learner', mustBeString($course, 'an enrolled course'));
    }
    if ($user !== null) {
        $this->actingAs(enrollmentUser($user));
    }
    $html = renderBlocksTemplate('{{ lms_course_list }}{{ courses }}{{ id }}={{ action }}{{ if enrolled }}+{{ /if }},{{ /courses }}{{ /lms_course_list }}');

    // Expect continue where enrolled, enroll on a free course, and view otherwise
    expect($html)->toBe($expected);
})->with([
    'a visitor' => [null, [], 'closed=view,free=enroll,open=view,'],
    'a learner enrolled in nothing' => ['learner', [], 'closed=view,free=enroll,open=view,'],
    'a learner enrolled in the free and closed courses' => ['learner', ['free', 'closed'], 'closed=continue+,free=continue+,open=view,'],
]);

it('gives each course its title, address and summary', function (): void {
    // Give the free course a summary, and render its values
    $free = enrollmentCourse('free', 'free');
    $free->set('summary', 'Learn the basics.');
    $free->set('title', 'Basics');
    $free->save();

    $html = renderBlocksTemplate('{{ lms_course_list access_mode="free" }}{{ courses }}{{ title }}|{{ url }}|{{ summary }}|{{ access_mode }}{{ /courses }}{{ /lms_course_list }}');

    // Expect the course's own values
    expect($html)->toBe('Basics|/lms_courses/free|Learn the basics.|free');
});

it('keeps a list of free or closed courses out of every cache, and leaves a list of open courses cacheable', function (string $mode, bool $perUser): void {
    // Render the list of one mode
    renderBlocksTemplate("{{ lms_course_list access_mode=\"{$mode}\" }}x{{ /lms_course_list }}");

    // Expect the page marked per user only when a link depends on who asks
    expect(request()->attributes->get(EnrollmentGuard::PER_USER) === true)->toBe($perUser);
})->with([
    'open' => ['open', false],
    'free' => ['free', true],
    'closed' => ['closed', true],
]);

it('draws nothing in the course list while the blocks or structure feature is off', function (string $feature): void {
    // Turn the feature off, and render the list
    config()->set("aether-lms.features.{$feature}", false);

    // Expect nothing drawn
    expect(renderBlocksTemplate('{{ lms_course_list }}x{{ /lms_course_list }}'))->toBe('');
})->with(['blocks', 'structure']);

it('shows a learner their progress in the course', function (): void {
    // Complete the free course's only lesson as an enrolled learner
    (new LearnerRecords)->enroll('learner', 'free');
    (new LearnerRecords)->completeLesson('learner', 'free-lesson');
    $this->actingAs(enrollmentUser('learner'));
    $html = renderBlocksTemplate('{{ lms_course_progress course="free" }}{{ course_id }}|{{ course_title }}|{{ course_url }}|{{ completed }}/{{ total }}|{{ percent }}{{ /lms_course_progress }}');

    // Expect the course and its counts, the enrollment its finished lessons complete, and the page marked per user
    expect($html)->toBe('free|free|/lms_courses/free|1/1|100')
        ->and((new LearnerRecords)->enrollment('learner', 'free')?->completed_at)->not->toBeNull()
        ->and(request()->attributes->get(EnrollmentGuard::PER_USER))->toBeTrue();
});

it('shows a visitor nothing, and keeps their page out of every cache', function (): void {
    // Render the progress for a visitor
    $html = renderBlocksTemplate('{{ lms_course_progress course="free" }}x{{ /lms_course_progress }}');

    // Expect nothing drawn, and the page marked per user so a learner is never served it
    expect($html)->toBe('')
        ->and(request()->attributes->get(EnrollmentGuard::PER_USER))->toBeTrue();
});

it('shows no progress for a course that is not live, or while the blocks, structure or progress feature is off', function (string $course, ?string $feature): void {
    // Turn the feature off, and render the progress for a learner
    if ($feature !== null) {
        config()->set("aether-lms.features.{$feature}", false);
    }
    $this->actingAs(enrollmentUser('learner'));
    $html = renderBlocksTemplate("{{ lms_course_progress course=\"{$course}\" }}x{{ /lms_course_progress }}");

    // Expect nothing drawn, and the page left cacheable
    expect($html)->toBe('')
        ->and(request()->attributes->get(EnrollmentGuard::PER_USER))->toBeNull();
})->with([
    'a draft course' => ['draft', null],
    'a missing course' => ['missing', null],
    'a lesson, not a course' => ['free-lesson', null],
    'blocks off' => ['free', 'blocks'],
    'structure off' => ['free', 'structure'],
    'progress off' => ['free', 'progress'],
]);

it('draws each block through the page builder wrapper', function (): void {
    // Render both block views for an enrolled learner, as a page builder loop would
    (new LearnerRecords)->enroll('learner', 'free');
    $this->actingAs(enrollmentUser('learner'));
    $list = renderBlock(CourseBlocks::COURSE_LIST, ['block_heading' => 'Our courses', 'access_modes' => ['free'], 'limit' => null]);
    $progress = renderBlock(CourseBlocks::COURSE_PROGRESS, ['block_heading' => 'Your progress', 'course' => enrollmentCourse('free', 'free')]);

    // Expect the wrapper, the heading and the content of each
    expect($list)->toContain('lms-course-list')
        ->and($list)->toContain('Our&nbsp;courses')
        ->and($list)->toContain('href="/lms_courses/free">Continue')
        ->and($progress)->toContain('lms-course-progress')
        ->and($progress)->toContain('Your&nbsp;progress')
        ->and($progress)->toContain('0 of 1 lessons complete');
});

it('filters a placed course list by the access modes an editor ticked', function (): void {
    // Augment a stored course list as a page builder field does, so its checkboxes reach the view as Statamic gives them
    $fieldtype = mustBe(Fieldtype::class, new Field('page_builder', ['type' => 'aether_page_builder'])->fieldtype(), 'the page builder fieldtype');
    $augmented = mustBeArray($fieldtype->augment([['id' => 'a', 'type' => CourseBlocks::COURSE_LIST, 'block_heading' => 'Courses', 'access_modes' => ['free']]]), 'the augmented blocks');
    $set = mustExist($augmented[0] ?? null, 'the course list set');
    $values = mustBeStringKeyed($set instanceof Values ? $set->all() : $set, 'the course list values');

    // Render the block with those values
    $html = renderBlock(CourseBlocks::COURSE_LIST, $values);

    // Expect only the free course
    expect($html)->toContain('data-access-mode="free"')
        ->and($html)->not->toContain('data-access-mode="open"')
        ->and($html)->not->toContain('data-access-mode="closed"');
});

it('gives an open course the same link for everyone, so a list of open courses can be cached', function (): void {
    // Enroll a learner in the open course, as a course once free keeps its enrollments, and render the list for them
    (new LearnerRecords)->enroll('learner', 'open');
    $this->actingAs(enrollmentUser('learner'));
    $html = renderBlocksTemplate('{{ lms_course_list access_mode="open" }}{{ courses }}{{ action }}{{ if enrolled }}+{{ /if }}{{ /courses }}{{ /lms_course_list }}');

    // Expect the link a visitor gets, and the page left cacheable
    expect($html)->toBe('view')
        ->and(request()->attributes->get(EnrollmentGuard::PER_USER))->toBeNull();
});

it('offers no enroll link while the enrollment feature is off', function (): void {
    // Turn enrollment off, and render the free course's action for a learner
    config()->set('aether-lms.features.enrollment', false);
    $this->actingAs(enrollmentUser('learner'));

    // Expect a plain link to the course
    expect(renderBlocksTemplate('{{ lms_course_list access_mode="free" }}{{ courses }}{{ action }}{{ /courses }}{{ /lms_course_list }}'))->toBe('view');
});

it('makes the block views findable while the blocks are off, so a stored block still renders', function (): void {
    // Drop the views from the finder, turn the blocks off, and register as a provider booting with the switch off would
    $finder = mustBe(FileViewFinder::class, View::getFinder(), 'the view finder');
    $finder->setPaths(array_values(array_filter($finder->getPaths(), fn (mixed $path): bool => $path !== realpath(CourseBlocks::VIEWS))));

    config()->set('aether-lms.features.blocks', false);
    freshBlockRegistry();

    // Expect the views found, and drawing nothing
    expect($finder->getPaths())->toContain(realpath(CourseBlocks::VIEWS))
        ->and(trim(renderBlock(CourseBlocks::COURSE_LIST, ['block_heading' => 'Courses'])))->toBe('');
});

it('names the progress bar after its course, as plain text', function (): void {
    // Give the free course a title holding markup and a quote, and enroll a learner in it
    $free = enrollmentCourse('free', 'free');
    $free->set('title', 'Safe <b>lifting</b> "basics"');
    $free->save();
    (new LearnerRecords)->enroll('learner', 'free');
    $this->actingAs(enrollmentUser('learner'));

    $progress = renderBlock(CourseBlocks::COURSE_PROGRESS, ['block_heading' => 'Your progress', 'course' => $free]);

    // Expect the name a screen reader announces with the percentage (WCAG 4.1.2)
    expect($progress)->toContain('aria-label="Progress in Safe lifting &quot;basics&quot;">0%</progress>');
});

it('takes the course a progress block names as an entry, a query of one, or an id', function (mixed $course): void {
    // Enroll a learner and render the progress for each shape of the course value
    (new LearnerRecords)->enroll('learner', 'free');
    $this->actingAs(enrollmentUser('learner'));
    $value = $course instanceof Closure ? $course() : $course;

    // Expect the course found
    expect(renderBlocksTemplate('{{ lms_course_progress :course="course" }}{{ course_id }}{{ /lms_course_progress }}', ['course' => $value]))->toBe('free');
})->with([
    'an entry' => [fn (): mixed => Entry::find('free')],
    'a query of one' => [fn (): mixed => mustBe(QueryBuilder::class, Entry::query(), 'an entry query')->where('id', 'free')],
    'a list of one' => [fn (): mixed => collect([Entry::find('free')])],
    'an id' => ['free'],
]);

it('links a course only to a web address, escaped, in both blocks', function (string $redirect, ?string $href): void {
    // Give the free course a redirect, as a host's blueprint field could, and sign in an enrolled learner, for whom the progress block draws
    $free = enrollmentCourse('free', 'free');
    $free->set('redirect', $redirect);
    $free->save();
    (new LearnerRecords)->enroll('learner', 'free');
    $this->actingAs(enrollmentUser('learner'));

    $list = renderBlock(CourseBlocks::COURSE_LIST, ['block_heading' => 'Courses', 'access_modes' => ['free'], 'limit' => null]);
    $progress = renderBlock(CourseBlocks::COURSE_PROGRESS, ['block_heading' => 'Progress', 'course' => $free]);

    // Expect the escaped address, or no link at all
    if ($href === null) {
        expect($list)->toContain('lms-course-list__course')->not->toContain('lms-course-list__link')->not->toContain('javascript')
            ->and($progress)->toContain('lms-course-progress__summary')->not->toContain('<a ')->not->toContain('javascript');
    } else {
        expect($list)->toContain('class="lms-course-list__link" href="'.$href.'"')->not->toContain('<b>')
            ->and($progress)->toContain('<a href="'.$href.'">')->not->toContain('<b>');
    }
})->with([
    'a refused scheme' => ['javascript:alert(1)', null],
    'an address to escape' => ['/a"><b>x', '/a&quot;&gt;&lt;b&gt;x'],
]);

it('prints the course list description as text, escaped once', function (): void {
    // Render the block with typed markup and an entity in its description
    $html = renderBlock(CourseBlocks::COURSE_LIST, ['block_heading' => 'Courses', 'block_description' => 'Start<b>here</b>&amp;', 'access_modes' => ['free'], 'limit' => null]);

    // Expect the description as typed, with no tag of its own
    expect($html)->toContain('Start&lt;b&gt;here&lt;/b&gt;&amp;')
        ->not->toContain('<b>')
        ->not->toContain('&amp;amp;');
});
