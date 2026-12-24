# Aether LMS

A Statamic add-on for courses, lessons, topics and quizzes: it enrolls users, records their progress and quiz attempts, and issues certificates. It is the Statamic replacement for LearnDash on UAMS sites, tracked by [`UAMS-Web/aether-lms#18`](https://github.com/UAMS-Web/aether-lms/issues/18).

The add-on holds the course, lesson and topic structure and a configuration file with one switch per planned feature. The other features are planned in this repository's issues.

## Requirements

- PHP 8.4 or later
- Statamic 6.43.2 or later
- [`uams-web/aether-form-settings`](https://github.com/UAMS-Web/aether-form-settings) 0.7.1 or later, for quiz scoring, and [`uams-web/aether-page-builder`](https://github.com/UAMS-Web/aether-page-builder) 0.9.1 or later, for the course blocks; Composer installs both
- For certificates: Node 22 or later, the [`puppeteer`](https://pptr.dev) npm package and a browser on every server that issues them (see [Certificates](#certificates)); Composer installs [`spatie/browsershot`](https://github.com/spatie/browsershot), which drives them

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

The command also creates `lms_quizzes` (see [Quizzes](#quizzes)) while `features.quizzes` is on, and `lms_certificates` (see [Certificates](#certificates)) while `features.certificates` is on. It creates only the collections that are missing and leaves an existing one as it is, so it is safe to run again. With `features.structure` off it creates nothing and the blueprints are not served.

Statamic 6.43 and 6.44 cannot read a collection blueprint served from an add-on, so a site on either release applies `statamic-blueprint-namespace-slash.patch` from [`uams-web/patches-statamic-cms`](https://github.com/UAMS-Web/patches-statamic-cms). Statamic 6.45.0 carries the fix.

## Course views

The add-on ships Antlers templates for the three collections, `aether-lms::course`, `aether-lms::lesson` and `aether-lms::topic`, which the install command sets on the collections it creates. They draw inside the site's layout with one `h1`: the course page shows its summary, the learner's progress, the enroll control and the lessons with their completion marks; a lesson or topic page shows the way back to its course, its content, its quizzes, the control that marks it complete, and the previous and next lessons or topics. The locked and not-enrolled pages are drawn in the layout `views.layout` names, or as a document of their own where the site has none, and each names what the learner should do. A small stylesheet, linked by `{{ lms_styles }}`, reads the site's Bootstrap theme variables and draws a visible keyboard focus ring on every link, button and field. `php artisan vendor:publish --tag=aether-lms-views` copies the views to `resources/views/vendor/aether-lms/`, where a site's copy replaces the add-on's. The [Tags](https://github.com/UAMS-Web/aether-lms/wiki/Tags#lms_outline) page lists `lms_outline` and `lms_styles`.

## Quizzes

The add-on serves the blueprint of a fourth collection, `lms_quizzes`, while both `features.structure` and `features.quizzes` are on. A quiz belongs to one course, lesson or topic (required), has a pass mark as a percentage (required), an optional attempt limit, optional letter grades and its questions. A choice question is answered with one answer (radio buttons or a drop-down list) or several (checkboxes), optionally with weighted answers, each of which then needs a weight, and must mark exactly one correct answer, or at least one for checkboxes. A free-text question is answered in words.

`UAMSWeb\Aether\Lms\Quizzes\QuizScoring::score($quiz, $answers)` scores a set of answers with [`uams-web/aether-form-settings`](https://github.com/UAMS-Web/aether-form-settings)' quiz scorer, so a choice question earns what the same question on a quiz form earns. It returns the points, the percentage, the letter grade and whether the pass mark was met. Answers are keyed by each question's row id, and a choice answer is an answer's label, or a list of labels for checkboxes. Free-text questions are left out of the score, and a quiz that has one always reports `pending` from `status()`, rather than passed or failed, because its free-text answers need a person to grade them; recording that review is left to the later attempts work.

Place a quiz on a page with `{{ lms_quiz quiz="<quiz id>" }}`. It renders the add-on's `quiz` view, which a site overrides at `resources/views/vendor/aether-lms/quiz.blade.php`. Each choice question is rendered through aether-form-settings' own quiz field view, so only the answer labels reach the page, and each free-text question as a textarea. A learner submits to `POST /!/aether-lms/quiz/{quiz}`, which needs the session's CSRF token and allows `quizzes.submissions_per_minute` submissions a minute (10 by default). The submission scores the answers, records an attempt in `lms_quiz_attempts` with what was submitted, and returns the learner to the page, where the tag shows the result: the percentage, pass or fail, the grade and each question's explanation.

A quiz is taken by a signed-in user who may view its course (an enrolled learner, staff, or anyone on an open course), until they reach the quiz's attempt limit. In place of the form, the tag shows a visitor a sign-in link, a user who is not enrolled the way to enroll, and a user at the limit that no attempts remain. A submission by a user who may not view the course is refused with the explanation page.

An attempt at a quiz with a free-text question is recorded as pending review and not passed, and the learner is told their result waits for review. Reviewing it is not part of this release.

A page that renders `{{ lms_quiz }}` is sent with `X-Statamic-Uncacheable` and `Cache-Control: private, no-store`, so Statamic's static cache never serves one learner's result or standing to another. A choice answer longer than 1,000 characters, a free-text answer longer than 10,000, or an answer in the wrong shape sends the learner back with the error beside the question and uses no attempt. The attempt limit is enforced under a lock in the site's cache store, which holds across concurrent requests only on a store every web worker shares and that supports locks (`file` on one server, `redis` or `database`).

## Learner records

Enrollments, completed lessons and topics, quiz attempts and issued certificates live in four database tables: `lms_enrollments`, `lms_progress`, `lms_quiz_attempts` and `lms_certificate_issued`. Create them with the host's own migrations:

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
| `UAMSWeb\Aether\Lms\Events\CertificateIssued` | a learner is issued a certificate for a course, once |

The tables are tested on SQLite, MySQL and PostgreSQL.

## Enrollment

A course's access mode decides who sees its lessons and topics:

| Mode | Who enrolls | Who views lessons and topics |
| --- | --- | --- |
| `open` | nobody needs to | anyone |
| `free` | a signed-in user, themselves | enrolled users and staff |
| `closed` | staff (a later release), or a user group | enrolled users and staff |

Staff are super users and users who may view `lms_courses` entries in the Control Panel. Anyone else who opens a lesson or topic of a `free` or `closed` course gets a page explaining why, with a 403 status, in place of the lesson. A lesson or topic whose course is missing or unpublished is not found, and so is a draft lesson or topic of a `free` or `closed` course, to anyone but staff. A localized lesson, topic or course follows the course it localizes, and an enrollment is recorded against that course.

The lessons and topics of a `free` or `closed` course, and the course's own page, are never stored by Statamic's static cache, so one learner's page is not served to another. Saving a course removes its lessons' and topics' pages from the static cache, so a page cached while the course was `open` stops being served once the mode changes. Turning the `enrollment` feature on does not: clear the static cache (`php please static:clear`) after turning it on.

The guard covers a lesson's or topic's own page. Lesson content printed anywhere else is not checked: a `collection`, `entries` or `nav` tag on another page, a `Route::statamic()` route that loads a lesson, the REST and GraphQL APIs, search results and sitemaps. Keep those off `lms_lessons` and `lms_topics`, or filter them with the enrollment state yourself.

Put the enroll control on a course page with the `lms_enroll` tag:

```antlers
{{ lms_enroll }}
```

It shows a signed-in user an enroll button for a `free` course, and a visitor a sign-in link that comes back to the course. The add-on has no sign-in page: set `AETHER_LMS_LOGIN_URL` (default `/login`) to the site's own. Used as a pair, the tag gives its contents `access_mode`, `signed_in`, `enrolled`, `can_enroll`, `enroll_url`, `login_url`, `course_title` and `course_url`. The button posts to `/!/aether-lms/enroll/{course}`, which checks the CSRF token and allows `AETHER_LMS_ENROLL_ATTEMPTS` (default 10) requests a minute per user. The control differs from user to user except on an `open` course; on any page other than the course's own, such as a course catalog, wrap it in `{{ nocache }}…{{ /nocache }}` so the static cache does not store one user's control for another.

### Enrolling a user group

A course's **User groups** field enrolls every member of the Statamic user groups it names in a `free` or `closed` course, including members added later. A member opens the course's lessons and topics without enrolling, and the add-on records their enrollment the first time they open one, complete one or submit one of its quizzes. An enrollment recorded that way lasts only while the user stays in one of the course's groups: removing them from the group, removing the group from the course or deleting the group ends their access, and keeps their enrollment, completions and quiz attempts. A member who enrolls themselves in a `free` course keeps that enrollment after leaving the group.

Members who have not opened a lesson have no enrollment recorded yet. To record one for every current member, for reports that read them, run:

```bash
php artisan aether-lms:enroll-groups
php artisan aether-lms:enroll-groups --course=<course id>
```

It reports how many enrollments it wrote for each course, skips `open` courses and groups that do not exist, and writes nothing a second time. The `groups` feature switch (`AETHER_LMS_GROUPS`) turns group enrollment off; the field is then ignored and the command refuses to run.

To restyle the control or the explanation page, copy `resources/views/enroll.blade.php` or `not-enrolled.blade.php` to the site's `resources/views/vendor/aether-lms/`.

## Progress

While `features.progress` and `features.structure` are on, a learner records their progress through a course, one lesson or topic at a time. Progress is kept against the entry as written, so completing a lesson in one site completes it in every site.

Put the completion control on a lesson or topic page with the `lms_complete` tag:

```antlers
{{ lms_complete }}
```

It shows a learner who may view the course a button that posts to `/!/aether-lms/complete/{entry}`, which checks the CSRF token and allows `AETHER_LMS_COMPLETIONS` (default 30) requests a minute per user. Once the entry is complete it says so. A visitor is asked to sign in, and a user who may not view the course is told to enroll. Pass `entry="<id>"` to place it elsewhere. Used as a pair, it gives its contents these values:

- `completed`, `signed_in` and `can_view`.
- `has_quiz`, `locked`, `locked_by_title` and `locked_by_url`.
- `entry_type` (`lesson` or `topic`), `submit_url`, `login_url` and `refusal`.

A lesson or topic that owns a live quiz cannot be completed by hand. It completes when the learner has passed every live quiz it owns, at each quiz's own pass mark. An attempt waiting for review counts as not passed.

Show how much of a course a learner has completed with the `lms_progress` tag:

```antlers
{{ lms_progress }}%
{{ lms_progress course="<course id>" }}{{ completed }} of {{ total }} lessons{{ /lms_progress }}
```

Alone, it renders the whole percentage of the course's lessons completed. As a pair, it gives `percent` (to two decimal places), `completed` and `total`. Without a `course` parameter it takes the course of the page it is on: a course, or a lesson or topic of one. A course's lessons are the published lessons its `lessons` field lists that name it as their course. Topics are recorded but do not count towards the course. Completing a course's last remaining lesson completes the learner's enrollment and dispatches `CourseCompleted` once. A learner on an `open` course has no enrollment, so the course is never marked complete for them.

Switch on a course's `Linear progression` to open its lessons in order. A lesson then shows a locked page, with a 403 status, until the learner has completed every lesson before it. The page names the first such lesson, and a topic is locked with its lesson. Its quizzes refuse a submission and its completion control is refused until then. Staff are never locked out. A visitor, who has completed nothing, sees only the first lesson. The locked page applies in every access mode, and with `features.enrollment` off. The lessons and topics of a course with linear progression are never stored by the static cache.

The two tags draw a different result for each user, so any page that renders either is sent uncacheable. To restyle the control or the locked page, copy `resources/views/complete.blade.php` or `locked.blade.php` to the site's `resources/views/vendor/aether-lms/`.

## Page builder blocks

While `features.blocks` and `features.structure` are on, the add-on registers two blocks with the page builder, so editors place them like any other block:

- **Course List** (`uamsweb_block_lms_course_list`) lists the site's published courses by title, each with its summary and a link: *Continue* for a `free` or `closed` course the user is enrolled in, *Enroll* for a `free` course they are not (while enrollment is on), and *View course* otherwise, an `open` course always. Its *Access modes* boxes narrow it to some modes, and *Limit* caps how many it lists. A list holding a `free` or `closed` course is sent uncacheable, since its links depend on who asks; a list of `open` courses reads the same for everyone and stays cacheable.
- **Course Progress** (`uamsweb_block_lms_course_progress`) shows the signed-in learner's progress in the course it names: the lessons completed of the total, and a progress bar. It shows a visitor nothing, and its page is always sent uncacheable.

Each block draws nothing while the switches are off, so a page that stored one keeps rendering. To take one block out of the picker alone, list its handle in the page builder's `blocks.disabled` config; a page that already holds that block keeps drawing it. A site overrides a block's view at `resources/views/page_builder/_<handle>.antlers.html`, and can draw the same data itself with the `{{ lms_course_list }}` and `{{ lms_course_progress course="<id>" }}` tag pairs.

## Certificates

While `features.certificates` and `features.structure` are on, completing a course that has a certificate template issues the learner a certificate, once, however many times the completion is announced. The add-on serves the blueprint of `lms_certificates`: each template names its course and has a heading and a body, in which `{learner_name}`, `{course_title}` and `{completion_date}` are replaced. A blank line in the body starts a paragraph. When more than one published template names a course, the first by id is used. A template gets an optional logo field when the site has an asset container to pick it from: the one named in `certificates.logo_container`, or the site's only container.

The certificate keeps the learner's name (their email address when they have none), the course title and the completion date as they were when it was issued, with a 12-character verification code. `{{ lms_certificate }}` on a course page, or a lesson or topic of one, renders the signed-in learner's download address; as a pair it gives `issued`, `code`, `completed_on`, `download_url` and `verify_url`, and a page that renders it is sent uncacheable. It also issues a learner's missing certificate when they completed the course before the template was published, or when issuing failed at completion, which is logged as `Aether LMS could not issue a certificate.` and never fails the completion. Its learner and staff download it from `GET /!/aether-lms/certificates/{code}/download`; anyone else, a visitor included, is refused with 403. Anyone can check a code at `GET /!/aether-lms/certificates/{code}`, which shows only that it is valid, the course and the date, never the learner. Both routes allow `certificates.requests_per_minute` requests a minute (30 by default).

The certificate is rendered to a PDF the first time it is downloaded, by a headless Chromium through `spatie/browsershot`, and stored on `certificates.disk` (the private `local` disk by default); every later download serves the stored file. Chromium's PDF is tagged, with its language set and its title shown, which makes it readable by assistive technology; nothing in this repository validates it against PDF/UA. Each server that issues certificates needs:

```bash
npm install puppeteer
npx puppeteer browsers install chrome-headless-shell
```

run in the site's root, with Node 22 or later. Where Browsershot cannot find Node, npm, the `node_modules` holding Puppeteer or the browser on its own, name them in `certificates.browsershot`; a container that cannot run Chromium's sandbox needs `no_sandbox`. When a PDF cannot be rendered, the download answers 503 with a page saying the certificate is safe, and the error is logged with its code. To restyle the certificate, copy `resources/views/certificate.blade.php` to the site's `resources/views/vendor/aether-lms/`, keeping its `lang` attribute, title and heading. Revoking, reissuing and emailing certificates are not part of this release.

## Learner dashboard

While `features.dashboard` and `features.structure` are on, `{{ lms_dashboard }}` gives a signed-in learner one place to see what they are enrolled in: each course with its progress, the next lesson to take or the date it was completed and its certificate link, then the certificates they have earned and their latest quiz attempts. Place it on a page of its own, below the page's `h1`. It renders the add-on's `dashboard` view, which a site overrides at `resources/views/vendor/aether-lms/dashboard.antlers.html`, and as a pair gives the same values to the site's own markup. It shows a visitor nothing, and a page that renders it is sent uncacheable. The [Tags](https://github.com/UAMS-Web/aether-lms/wiki/Tags#lms_dashboard) page lists its values.

## License

MIT. See [`LICENSE`](LICENSE).

## Development

`composer ci` runs the gate: the repository guards, Pint, Rector, Larastan and the `Unit` and `Integration` suites. Developing against a host application is covered in [the development guide](docs/DEVELOPMENT.md), and the Packagist and Marketplace steps in [the submission checklist](docs/SUBMISSION.md). `AGENTS.md` lists the commands and the layout.

Where this repository started, and why it is the way it is, is recorded in `docs/DECISIONS.md`.
