<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Blocks;

use Illuminate\Support\Facades\View;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\Lms\Features;
use UAMSWeb\Aether\Lms\Structure\Structure;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;

/**
 * The course list and course progress blocks the add-on offers the page builder.
 *
 * Each block is a fieldset served as `aether-lms::<handle>` and a view named as the
 * page builder's templates call a block, `page_builder/<handle>`. Both are offered
 * while the `blocks` and `structure` features are on and the `lms_courses`
 * collection exists: the course progress block's fieldset names that collection,
 * and a page builder form that offered it before `aether-lms:install-collections`
 * ran would fail to open. The views are always findable,
 * so a page that stored a block before the switch went off still renders: the tag in
 * each view then draws nothing. The page builder's `blocks.disabled` config list turns
 * either block off by handle.
 */
final class CourseBlocks
{
    /**
     * The handle of the block that lists courses.
     */
    public const string COURSE_LIST = 'uamsweb_block_lms_course_list';

    /**
     * The handle of the block that shows the user's progress in one course.
     */
    public const string COURSE_PROGRESS = 'uamsweb_block_lms_course_progress';

    /**
     * Where the blocks' views live, as a view location holding `page_builder/`.
     */
    public const string VIEWS = __DIR__.'/../../resources/blocks';

    /**
     * Whether the blocks are offered and drawn.
     *
     * @return bool True while the `blocks` and `structure` features are on.
     */
    public static function enabled(): bool
    {
        return Features::enabled(Features::BLOCKS) && Features::enabled(Features::STRUCTURE);
    }

    /**
     * Make the blocks' views findable, and register the blocks while they are on and the course collection exists.
     *
     * @param  BlockRegistry  $registry  The page builder's registry.
     */
    public static function register(BlockRegistry $registry): void
    {
        // Let a stored block find its view whatever the switches say, so the page still renders
        View::addLocation(self::VIEWS);

        // Offer the blocks in the picker only while they are on and the course collection they name exists
        if (! self::enabled() || ! Collection::handleExists(Structure::COURSES)) {
            return;
        }

        $registry->registerBlock(self::COURSE_LIST, 'aether-lms::'.self::COURSE_LIST, [
            'display' => 'Course List',
            'instructions' => 'Published courses, each with its summary and a link to enroll or continue.',
            'icon' => 'content-book-open',
            'group' => 'interactive',
            'order' => 70,
        ]);
        $registry->registerBlock(self::COURSE_PROGRESS, 'aether-lms::'.self::COURSE_PROGRESS, [
            'display' => 'Course Progress',
            'instructions' => "The signed-in learner's progress in one course. Visitors see nothing.",
            'icon' => 'content-book-open',
            'group' => 'interactive',
            'order' => 71,
        ]);
    }
}
