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

The add-on serves the blueprints of three collections: `lms_courses`, `lms_lessons` and `lms_topics`. A course has an access mode (`open`, `free` or `closed`), a summary and its lessons in order. A lesson belongs to one course and lists its topics in order. A topic belongs to one lesson. Lessons and topics are built with the page builder, whose video sets import the `digital_source_type` fieldset from the site itself, as [`aether-shared`'s reference](https://github.com/UAMS-Web/aether-shared/wiki/Reference) describes. A lesson saved without a course, or a topic without a lesson, fails validation.

The collections themselves live in the site's content, so create them once:

```bash
php artisan aether-lms:install-collections
```

The command creates only the collections that are missing and leaves an existing one as it is, so it is safe to run again. With `features.structure` off it creates nothing and the blueprints are not served.

Statamic 6.43 and 6.44 cannot read a collection blueprint served from an add-on, so a site on either release applies `statamic-blueprint-namespace-slash.patch` from [`uams-web/patches-statamic-cms`](https://github.com/UAMS-Web/patches-statamic-cms). Statamic 6.45.0 carries the fix.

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

## License

MIT. See [`LICENSE`](LICENSE).

## Development

`composer ci` runs the gate: the repository guards, Pint, Rector, Larastan and the `Unit` and `Integration` suites. Developing against a host application is covered in [the development guide](docs/DEVELOPMENT.md), and the Packagist and Marketplace steps in [the submission checklist](docs/SUBMISSION.md). `AGENTS.md` lists the commands and the layout.

Where this repository started, and why it is the way it is, is recorded in `docs/DECISIONS.md`.
