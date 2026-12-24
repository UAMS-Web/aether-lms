# Aether LMS

A Statamic add-on for courses, lessons, topics and quizzes: it enrolls users, records their progress and quiz attempts, and issues certificates. It is the Statamic replacement for LearnDash on UAMS sites, tracked by [`UAMS-Web/aether-lms#18`](https://github.com/UAMS-Web/aether-lms/issues/18).

The add-on holds the course, lesson and topic structure and a configuration file with one switch per planned feature. The other features are planned in this repository's issues.

## Requirements

- PHP 8.4 or later
- Statamic 6.43.2 or later
- [`uams-web/aether-form-settings`](https://github.com/UAMS-Web/aether-form-settings) 0.7.1 or later, for quiz scoring, and [`uams-web/aether-page-builder`](https://github.com/UAMS-Web/aether-page-builder) 0.9.1 or later, for the course blocks; Composer installs both

## Installation

```bash
composer require uams-web/aether-lms
```

Statamic discovers the service provider through `extra.laravel.providers` in `composer.json`, so there is nothing to register by hand. To change the add-on's settings, publish its configuration to the host's `config/` directory, where each feature has a switch that is on by default:

```bash
php artisan vendor:publish --tag=aether-lms-config
```

## Courses, lessons and topics

The add-on serves the blueprints of three collections: `lms_courses`, `lms_lessons` and `lms_topics`. A course has an access mode (`open`, `free` or `closed`), a summary and its lessons in order. A lesson belongs to one course and lists its topics in order. A topic belongs to one lesson. Lessons and topics are built with the page builder, whose video sets import the `digital_source_type` fieldset from the site itself, as [`aether-shared`'s reference](https://github.com/UAMS-Web/aether-shared/wiki/Reference) describes. A lesson saved without a course, or a topic without a lesson, fails validation, and so does a course that lists one lesson twice. On a multi-site install every site follows the order of the origin course's `lessons`; a lesson's previous and next lessons, and its course, are their localizations in the lesson's site, or the origin entries where that site has none; an unpublished localization is skipped rather than replaced by its origin.

The collections themselves live in the site's content, so create them once:

```bash
php artisan aether-lms:install-collections
```

The command also creates `lms_quizzes` (see [Quizzes](#quizzes)) while `features.quizzes` is on. It creates only the collections that are missing and leaves an existing one as it is, so it is safe to run again. With `features.structure` off it creates nothing and the blueprints are not served.

Statamic 6.43 and 6.44 cannot read a collection blueprint served from an add-on, so a site on either release applies `statamic-blueprint-namespace-slash.patch` from [`uams-web/patches-statamic-cms`](https://github.com/UAMS-Web/patches-statamic-cms). Statamic 6.45.0 carries the fix.

## Quizzes

The add-on serves the blueprint of a fourth collection, `lms_quizzes`, while both `features.structure` and `features.quizzes` are on. A quiz belongs to one course, lesson or topic (required), has a pass mark as a percentage (required), an optional attempt limit, optional letter grades and its questions. A choice question is answered with one answer (radio buttons or a drop-down list) or several (checkboxes), optionally with weighted answers, each of which then needs a weight, and must mark exactly one correct answer, or at least one for checkboxes. A free-text question is answered in words.

`UAMSWeb\Aether\Lms\Quizzes\QuizScoring::score($quiz, $answers)` scores a set of answers with [`uams-web/aether-form-settings`](https://github.com/UAMS-Web/aether-form-settings)' quiz scorer, so a choice question earns what the same question on a quiz form earns. It returns the points, the percentage, the letter grade and whether the pass mark was met. Answers are keyed by each question's row id, and a choice answer is an answer's label, or a list of labels for checkboxes. Free-text questions are left out of the score, and a quiz that has one always reports `pending` from `status()`, rather than passed or failed, because its free-text answers need a person to grade them; recording that review is left to the later attempts work.

Place a quiz on a page with `{{ lms_quiz quiz="<quiz id>" }}`. It renders the add-on's `quiz` view, which a site overrides at `resources/views/vendor/aether-lms/quiz.blade.php`. Each choice question is rendered through aether-form-settings' own quiz field view, so only the answer labels reach the page, and each free-text question as a textarea. A learner submits to `POST /!/aether-lms/quiz/{quiz}`, which needs the session's CSRF token and allows `quizzes.submissions_per_minute` submissions a minute (10 by default). The submission scores the answers, records an attempt in `lms_quiz_attempts` with what was submitted, and returns the learner to the page, where the tag shows the result: the percentage, pass or fail, the grade and each question's explanation.

A quiz is taken by a signed-in user who may view its course (an enrolled learner, staff, or anyone on an open course), until they reach the quiz's attempt limit. In place of the form, the tag shows a visitor a sign-in link, a user who is not enrolled the way to enroll, and a user at the limit that no attempts remain. A submission by a user who may not view the course is refused with the explanation page.

An attempt at a quiz with a free-text question is recorded as pending review and not passed, and the learner is told their result waits for review. Reviewing it is not part of this release.

A page that renders `{{ lms_quiz }}` is sent with `X-Statamic-Uncacheable` and `Cache-Control: private, no-store`, so Statamic's static cache never serves one learner's result or standing to another. A choice answer longer than 1,000 characters, a free-text answer longer than 10,000, or an answer in the wrong shape sends the learner back with the error beside the question and uses no attempt. The attempt limit is enforced under a lock in the site's cache store, which holds across concurrent requests only on a store every web worker shares and that supports locks (`file` on one server, `redis` or `database`).

## Learner records

Enrollments, completed lessons and topics, and quiz attempts live in three database tables: `lms_enrollments`, `lms_progress` and `lms_quiz_attempts`. Create them with the host's own migrations:

```bash
php artisan migrate
```

Every read and write goes through `UAMSWeb\Aether\Lms\Records\LearnerRecords`. Enrolling a learner in a course, completing a lesson or topic, and completing a course each happen once: repeating one leaves one row and fires no second event. A learner and an entry are stored by their Statamic ids. The add-on fires these events, which a site can listen for:

| Event | Fired when |
| --- | --- |
| `UAMSWeb\Aether\Lms\Events\LearnerEnrolled` | a learner is enrolled in a course for the first time |
| `UAMSWeb\Aether\Lms\Events\LessonCompleted` | a learner completes a lesson or topic for the first time |
| `UAMSWeb\Aether\Lms\Events\QuizPassed` | a quiz attempt passes and no answer waits on review |
| `UAMSWeb\Aether\Lms\Events\CourseCompleted` | a learner's enrollment in a course is completed for the first time |

The tables are tested on SQLite, MySQL and PostgreSQL.

## Enrollment

A course's access mode decides who sees its lessons and topics:

| Mode | Who enrolls | Who views lessons and topics |
| --- | --- | --- |
| `open` | nobody needs to | anyone |
| `free` | a signed-in user, themselves | enrolled users and staff |
| `closed` | staff (a later release) | enrolled users and staff |

Staff are super users and users who may view `lms_courses` entries in the Control Panel. Anyone else who opens a lesson or topic of a `free` or `closed` course gets a page explaining why, with a 403 status, in place of the lesson. A lesson or topic whose course is missing or unpublished is not found, and so is a draft lesson or topic of a `free` or `closed` course, to anyone but staff. A localized lesson, topic or course follows the course it localizes, and an enrollment is recorded against that course.

The lessons and topics of a `free` or `closed` course, and the course's own page, are never stored by Statamic's static cache, so one learner's page is not served to another. Saving a course removes its lessons' and topics' pages from the static cache, so a page cached while the course was `open` stops being served once the mode changes. Turning the `enrollment` feature on does not: clear the static cache (`php please static:clear`) after turning it on.

The guard covers a lesson's or topic's own page. Lesson content printed anywhere else is not checked: a `collection`, `entries` or `nav` tag on another page, a `Route::statamic()` route that loads a lesson, the REST and GraphQL APIs, search results and sitemaps. Keep those off `lms_lessons` and `lms_topics`, or filter them with the enrollment state yourself.

Put the enroll control on a course page with the `lms_enroll` tag:

```antlers
{{ lms_enroll }}
```

It shows a signed-in user an enroll button for a `free` course, and a visitor a sign-in link that comes back to the course. The add-on has no sign-in page: set `AETHER_LMS_LOGIN_URL` (default `/login`) to the site's own. Used as a pair, the tag gives its contents `access_mode`, `signed_in`, `enrolled`, `can_enroll`, `enroll_url`, `login_url`, `course_title` and `course_url`. The button posts to `/!/aether-lms/enroll/{course}`, which checks the CSRF token and allows `AETHER_LMS_ENROLL_ATTEMPTS` (default 10) requests a minute per user. The control differs from user to user except on an `open` course; on any page other than the course's own, such as a course catalog, wrap it in `{{ nocache }}…{{ /nocache }}` so the static cache does not store one user's control for another.

To restyle the control or the explanation page, copy `resources/views/enroll.blade.php` or `not-enrolled.blade.php` to the site's `resources/views/vendor/aether-lms/`.

## License

MIT. See [`LICENSE`](LICENSE).

## Development

`composer ci` runs the gate: the repository guards, Pint, Rector, Larastan and the `Unit` and `Integration` suites. Developing against a host application is covered in [the development guide](docs/DEVELOPMENT.md), and the Packagist and Marketplace steps in [the submission checklist](docs/SUBMISSION.md). `AGENTS.md` lists the commands and the layout.

Where this repository started, and why it is the way it is, is recorded in `docs/DECISIONS.md`.
