The Artisan commands, the routes the tags' controls post to, the tables that hold learner records, and the events a site can listen for.

## Commands

| Command | What it does |
| --- | --- |
| `php artisan aether-lms:install-collections` | Creates `lms_courses`, `lms_lessons`, `lms_topics` and, while `features.quizzes` is on, `lms_quizzes`, each only if it is missing. Refuses with `features.structure` off. |
| `php artisan aether-lms:enroll-groups [--course=<id>]` | Records an enrollment for every current member of each live course's user groups, or one course's. Prints the count per course and in total, skips `open` courses and groups that do not exist, and writes nothing a second time. Refuses with `features.enrollment` or `features.groups` off, or for an id that names no live course. |
| `php artisan migrate` | The site's own migrations, which create the add-on's tables below. |

## Routes

Each is served under Statamic's action prefix, checks the session's CSRF token, and is rate limited per user (see [Configuration](Configuration.md)).

| Route | Posted by | Does |
| --- | --- | --- |
| `POST /!/aether-lms/enroll/{course}` | `lms_enroll` | Enrolls the user in a `free` course. |
| `POST /!/aether-lms/complete/{entry}` | `lms_complete` | Marks a lesson or topic complete, completing the course with its last lesson. |
| `POST /!/aether-lms/quiz/{quiz}` | `lms_quiz` | Scores a submission and records an attempt. |

## Tables

| Table | Holds |
| --- | --- |
| `lms_enrollments` | One row per learner and course: when they enrolled, when they completed it, and whether the row was written through a user group. |
| `lms_progress` | One row per learner and completed lesson or topic. |
| `lms_quiz_attempts` | Each quiz attempt: score, percentage, passed, pending review, and the answers submitted. |

A learner and an entry are stored by their Statamic ids. Every read and write goes through `UAMSWeb\Aether\Lms\Records\LearnerRecords`.

## Events

| Event | Fired when |
| --- | --- |
| `UAMSWeb\Aether\Lms\Events\LearnerEnrolled` | A learner is enrolled in a course for the first time, by themselves or through a group. |
| `UAMSWeb\Aether\Lms\Events\LessonCompleted` | A learner completes a lesson or topic for the first time. |
| `UAMSWeb\Aether\Lms\Events\QuizPassed` | A quiz attempt passes and no answer waits on review. |
| `UAMSWeb\Aether\Lms\Events\CourseCompleted` | A learner's enrollment in a course is completed for the first time. |
