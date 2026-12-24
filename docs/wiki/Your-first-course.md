By the end of this page a learner can enroll in a free course, open its lessons, mark each one complete and see their progress reach 100%.

It assumes the add-on is installed (see [Installation (README)](https://github.com/UAMS-Web/aether-lms#installation)) on a Statamic site whose front end lets users sign in, with every feature switch left on.

## 1. Create the collections and tables

```bash
php artisan aether-lms:install-collections
php artisan migrate
```

The first command prints `Created: lms_courses`, `Created: lms_lessons`, `Created: lms_topics` and `Created: lms_quizzes`. The second creates the `lms_enrollments`, `lms_progress` and `lms_quiz_attempts` tables. Run either again at any time: an existing collection prints `Exists:` and is left alone.

**Note:** on Statamic 6.43 or 6.44 the Control Panel cannot read the add-on's blueprints until the site applies a patch. See [the troubleshooting entry](Troubleshooting.md#a-courses-entry-form-has-no-fields-or-the-blueprint-is-not-found).

## 2. Give the collections a route and a template

In the Control Panel, open each of **Courses** and **Lessons** under *Collections*, choose *Configure*, and set a route and a template, for example `/courses/{slug}` with the template `lms_course`, and `/lessons/{slug}` with `lms_lesson`. The add-on serves the blueprints but leaves the URLs and the templates to the site.

## 3. Put the controls in the templates

In `resources/views/lms_course.antlers.html`:

```antlers
<h1>{{ title }}</h1>
{{ summary }}
{{ lms_enroll }}
```

In `resources/views/lms_lesson.antlers.html`:

```antlers
<h1>{{ title }}</h1>
<p>{{ lms_progress }}% of the course complete</p>
{{ lms_complete }}
```

[Tags](Tags.md) lists everything each tag can show.

## 4. Create a course and its lessons

1. Under **Courses**, create a course titled `Getting started`, set *Access mode* to `free`, and save it.
2. Under **Lessons**, create two lessons, `Welcome` and `Next steps`, setting each one's *Course* to `Getting started`.
3. Open the course again, add both lessons to its *Lessons* field in that order, and save.

A lesson saved without a course fails validation, and so does a course that lists one lesson twice.

## 5. Enroll and complete it as a learner

1. Sign out of the Control Panel, or use a private window, and open `/lessons/welcome`. A page explains that the course takes enrollment, with a 403 status.
2. Sign in as an ordinary front-end user and open `/courses/getting-started`. The page shows an **Enroll in Getting started** button. Press it.
3. Open `/lessons/welcome`. The lesson shows `0% of the course complete` and a **Mark this lesson complete** button. Press it: the page says `You have completed this lesson.` and shows `50%`.
4. Complete `Next steps` the same way. Progress reads `100%`, and the learner's enrollment is marked complete.

## Go further

- [Enrolling a user group](Enrolling-a-user-group.md): give a closed course to everyone in a group.
- [Opening lessons in order](Opening-lessons-in-order.md): lock each lesson behind the ones before it, and complete a lesson with a quiz.
