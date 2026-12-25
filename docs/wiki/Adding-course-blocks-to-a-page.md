Put a course catalog or a learner's progress on a page built with the page builder, without editing a template.

It assumes the site renders its `page_builder` field the way the page builder's own blocks expect, calling `partial:page_builder/<block handle>` for each block.

The blocks appear in the picker once the collections are installed with `php artisan aether-lms:install-collections` (see [Your first course](Your-first-course.md)). Until the `lms_courses` collection exists they are not offered, so a page builder field's new-entry form opens as it did before the add-on was installed.

## Steps

1. Open the page in the Control Panel, and in its page builder field choose **Add block**. Under **Interactive**, pick **Course List** or **Course Progress**.
2. Give the block a heading, which is required, and answer *Hide the block heading?*: a hidden heading is kept for screen readers.
3. For **Course List**, tick the *Access modes* to list, or leave every box clear to list every published course, and set a *Limit* if the list should stop at a number of courses.
4. For **Course Progress**, choose the *Course*.
5. Save the page and view it.

The course list shows the site's published courses by title, each with its summary and a link: **Continue** for a `free` or `closed` course the user is enrolled in, **Enroll** for a `free` course they are not (while enrollment is on), and **View course** otherwise, an `open` course always. Draft and unpublished courses are left out, and so is a course published in this site but a draft where it was written. When no course matches, the block draws nothing.

The course progress block shows a signed-in learner `<course>: 2 of 5 lessons complete` and a progress bar. A visitor sees nothing.

**Note:** a page with a course list of `free` or `closed` courses, or with a course progress block, is never stored by the static cache, because what it shows depends on who asks. A course list of `open` courses only reads the same for everyone and stays cacheable.

## Turning the blocks off

Set `features.blocks` to `false` to take both blocks out of the picker. A page that already holds one keeps rendering, and the block draws nothing in its place. To take one block out of the picker alone, list its handle in the page builder's `blocks.disabled` config: `uamsweb_block_lms_course_list` or `uamsweb_block_lms_course_progress`. A page that already holds that block keeps drawing it; remove the block from the page, or turn `features.blocks` off, to stop it.

## Restyling

Copy the block's view from the add-on's `resources/blocks/page_builder/` to the site's `resources/views/page_builder/`, under the same name. The views draw their data from the `lms_course_list` and `lms_course_progress` tag pairs.

## Reference

- [Tags](Tags.md): `lms_course_list` and `lms_course_progress`.
- [Configuration](Configuration.md): the `blocks` switch.
