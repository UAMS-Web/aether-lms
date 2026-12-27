The Artisan commands, the routes the tags' controls post to, the tables that hold learner records, and the events a site can listen for.

## Commands

| Command | What it does |
| --- | --- |
| `php artisan aether-lms:install-collections` | Creates `lms_courses`, `lms_lessons`, `lms_topics`, `lms_quizzes` while `features.quizzes` is on, and `lms_certificates` while `features.certificates` is on, each only if it is missing. Refuses with `features.structure` off. |
| `php artisan aether-lms:enroll-groups [--course=<id>]` | Records an enrollment for every current member of each live course's user groups, or one course's. Prints the count per course and in total, skips `open` courses and groups that do not exist, and writes nothing a second time. Refuses with `features.enrollment` or `features.groups` off, or for an id that names no live course. |
| `php artisan migrate` | The site's own migrations, which create the add-on's tables below. |

## Routes

Each is served under Statamic's action prefix, checks the session's CSRF token, and is rate limited per user, or per address for a visitor (see [Configuration](Configuration.md)).

| Route | Posted by | Does |
| --- | --- | --- |
| `POST /!/aether-lms/enroll/{course}` | `lms_enroll` | Enrolls the user in a `free` course. |
| `POST /!/aether-lms/complete/{entry}` | `lms_complete` | Marks a lesson or topic complete, and completes an enrolled learner's course with its last lesson. |
| `POST /!/aether-lms/quiz/{quiz}` | `lms_quiz` | Scores a submission and records an attempt. |

The certificate routes are read with `GET`, so they carry no CSRF token; both share the `certificates.requests_per_minute` limit.

| Route | Who | Does |
| --- | --- | --- |
| `GET /!/aether-lms/assets/lms.css` | Anyone | Sends the add-on's front-end stylesheet. With the current `v` value, as `lms_styles` links it, the response is cached for a year. |
| `GET /!/aether-lms/certificates/{code}` | Anyone | Says whether the code is valid, with the course and the completion date and nothing about the learner. An unknown code answers 404. |
| `GET /!/aether-lms/certificates/{code}/download` | The certificate's learner, and staff | Sends the PDF, rendering and storing it on the first download. Anyone else gets 403; a render that fails answers 503. |

The Control Panel's reports are served under its prefix (`/cp` by default) to a super user or a user with the **View LMS reports** permission; anyone else gets 403, and while `features.reporting` or `features.structure` is off they answer 404. See [Reviewing learners and quiz results](Reviewing-learners-and-quiz-results.md).

| Route | Does |
| --- | --- |
| `GET /cp/aether-lms/reports?course={id}` | Shows a course's learners, 50 to a page. |
| `GET /cp/aether-lms/reports/export?course={id}` | Streams the course's report as CSV. |
| `GET /cp/aether-lms/reports/reviews` | Lists the quiz attempts pending review. |
| `POST /cp/aether-lms/reports/reviews/{attempt}` | Records a mark from 0 to 100 on an attempt pending review. |

## Tables

| Table | Holds |
| --- | --- |
| `lms_enrollments` | One row per learner and course: when they enrolled, when they completed it, and whether the row was written through a user group. |
| `lms_progress` | One row per learner and completed lesson or topic. |
| `lms_quiz_attempts` | Each quiz attempt: score, percentage, passed, pending review, the answers submitted, and, for an attempt a person marked, when and by whom. |
| `lms_certificate_issued` | One row per learner and course whose completion issued a certificate: the name, course title and completion date as issued, the template, the verification code, and where the PDF is stored once rendered. Created only by `UAMSWeb\Aether\Lms\Certificates\CertificateIssuer`. |

A learner and an entry are stored by their Statamic ids. Enrollments, completions and quiz attempts are written only through `UAMSWeb\Aether\Lms\Records\LearnerRecords`; the reports and tags also read the tables directly.

## Events

| Event | Fired when |
| --- | --- |
| `UAMSWeb\Aether\Lms\Events\LearnerEnrolled` | A learner is enrolled in a course for the first time, by themselves or through a group. |
| `UAMSWeb\Aether\Lms\Events\LessonCompleted` | A learner completes a lesson or topic for the first time. |
| `UAMSWeb\Aether\Lms\Events\QuizPassed` | A quiz attempt passes and no answer waits on review. |
| `UAMSWeb\Aether\Lms\Events\CourseCompleted` | A learner's enrollment in a course is completed for the first time. |
| `UAMSWeb\Aether\Lms\Events\CertificateIssued` | A learner is issued a certificate for a course, once per learner and course. |
