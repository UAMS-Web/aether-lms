By the end of this page a learner can enroll in a free course, open its lessons, mark each one complete and see their progress reach 100%.

It assumes the add-on is installed (see [Installation (README)](https://github.com/UAMS-Web/aether-lms#installation)) on a Statamic site whose front end lets users sign in, with every feature switch left on.

## 1. Create the collections and tables

```bash
php artisan aether-lms:install-collections
php artisan migrate
```

The first command prints `Created: lms_courses`, `Created: lms_lessons`, `Created: lms_topics`, `Created: lms_quizzes` and `Created: lms_certificates`. The second creates the `lms_enrollments`, `lms_progress`, `lms_quiz_attempts` and `lms_certificate_issued` tables. Run either again at any time: an existing collection prints `Exists:` and is left alone.

**Note:** on Statamic 6.43 or 6.44 the Control Panel cannot read the add-on's blueprints until the site applies a patch. See [the troubleshooting entry](Troubleshooting.md#a-courses-entry-form-has-no-fields-or-the-blueprint-is-not-found).

## 2. Give the collections a route

In the Control Panel, open each of **Courses**, **Lessons** and **Topics** under *Collections*, choose *Configure*, and set a route, for example `/courses/{slug}`, `/lessons/{slug}` and `/topics/{slug}`. The add-on serves the blueprints but leaves the URLs to the site.

The install command set each collection's template to the add-on's own: `aether-lms::course`, `aether-lms::lesson` and `aether-lms::topic`. They draw inside the site's layout, with one `h1`. The course page shows the summary, the learner's progress, the enroll control and the lessons with a mark for each one complete or locked; a lesson or topic page shows the way back to its course, its content, its quizzes, the control that marks it complete, and links to the previous and next lessons or topics.

## 3. Restyle or replace the templates (optional)

The templates link the add-on's small stylesheet, which reads the site's Bootstrap theme variables and draws a keyboard focus ring on every link and button. To change a template, copy it into the site:

```bash
php artisan vendor:publish --tag=aether-lms-views
```

A view in `resources/views/vendor/aether-lms/` replaces the add-on's view of the same name; delete the copies you do not change, so later releases still reach them. A collection created with v0.1.0, or given another template, keeps what it has: set it to the add-on's template under *Configure* to use these pages. **Note:** in v0.1.0 the `locked` and `not-enrolled` views were whole documents; they are now the content of a page the add-on wraps in the site's layout, so a copy made from v0.1.0 has to drop its `<html>`, `<head>` and `<body>`. [Tags](Tags.md) lists `lms_outline` and `lms_styles`, which the templates are built from, and every other tag.

## 4. Create a course and its lessons

1. Under **Courses**, create a course titled `Getting started`, set *Access mode* to `free`, and save it.
2. Under **Lessons**, create two lessons, `Welcome` and `Next steps`, setting each one's *Course* to `Getting started`.
3. Open the course again, add both lessons to its *Lessons* field in that order, and save.

A lesson saved without a course fails validation, and so does a course that lists one lesson twice.

## 5. Enroll and complete it as a learner

1. Sign out of the Control Panel, or use a private window, and open `/lessons/welcome`. A page explains that the course takes enrollment, with a 403 status.
2. Sign in as an ordinary front-end user and open `/courses/getting-started`. The page shows an **Enroll in Getting started** button. Press it.
3. Open `/lessons/welcome`. The lesson shows a **Mark this lesson complete** button and a link to the next lesson. Press it: the page says `You have completed this lesson.`, and the course page reads `1 of 2 lessons complete`.
4. Complete `Next steps` the same way. The course page reads `2 of 2 lessons complete`, and the learner's enrollment is marked complete.

## Go further

- [Enrolling a user group](Enrolling-a-user-group.md): give a closed course to everyone in a group.
- [Opening lessons in order](Opening-lessons-in-order.md): lock each lesson behind the ones before it, and complete a lesson with a quiz.
