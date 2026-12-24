The add-on's settings: one switch per feature, and the rate limits on the controls learners post. Publish the file to the site's `config/` directory to change it, or set the environment variable named beside each key:

```bash
php artisan vendor:publish --tag=aether-lms-config
```

## Feature switches

Each switch is on by default, and a switch missing from a published copy counts as on. Turning one off disables that feature alone.

| Key | Environment variable | Effect when off |
| --- | --- | --- |
| `features.structure` | `AETHER_LMS_STRUCTURE` | The course, lesson, topic and quiz blueprints are not served, `aether-lms:install-collections` refuses to run, the page builder blocks are withdrawn, progress stops, and so do quizzes: `lms_quiz` renders nothing and the quiz route answers 404. |
| `features.quizzes` | `AETHER_LMS_QUIZZES` | The quiz blueprint is not served, `aether-lms:install-collections` skips `lms_quizzes`, `lms_quiz` renders nothing, the quiz route answers 404, and a lesson with a quiz can be completed by hand. |
| `features.enrollment` | `AETHER_LMS_ENROLLMENT` | Every course's lessons and topics can be viewed by anyone, `lms_enroll` renders nothing, the enroll route answers 404, and `aether-lms:enroll-groups` refuses to run. Completing a lesson and taking a quiz in a `free` or `closed` course still need an enrollment, a group membership or staff. Linear progression still locks lessons. |
| `features.progress` | `AETHER_LMS_PROGRESS` | `lms_complete` and `lms_progress` render nothing, the completion route answers 404, and no lesson is locked. |
| `features.groups` | `AETHER_LMS_GROUPS` | A course's **User groups** field is ignored, and `aether-lms:enroll-groups` refuses to run. |
| `features.certificates` | `AETHER_LMS_CERTIFICATES` | Nothing yet: certificates are planned. |
| `features.dashboard` | `AETHER_LMS_DASHBOARD` | Nothing yet: the learner dashboard is planned. |
| `features.reporting` | `AETHER_LMS_REPORTING` | Nothing yet: reporting is planned. |
| `features.blocks` | `AETHER_LMS_BLOCKS` | The Course List and Course Progress blocks leave the page builder picker, and a page that stored one renders nothing in its place. To take one block out of the picker alone, list its handle in the page builder's `blocks.disabled` config; a page that already holds it keeps drawing it. |

## Enrollment and rate limits

| Key | Environment variable | Default | Effect |
| --- | --- | --- | --- |
| `enrollment.login_url` | `AETHER_LMS_LOGIN_URL` | `/login` | Where a visitor is sent to sign in. The add-on has no sign-in page of its own, and appends `redirect`, the path to come back to. |
| `enrollment.attempts_per_minute` | `AETHER_LMS_ENROLL_ATTEMPTS` | `10` | Enroll requests a minute, per user, or per address for a visitor. |
| `quizzes.submissions_per_minute` | `AETHER_LMS_QUIZ_SUBMISSIONS` | `10` | Quiz submissions a minute per user, across every quiz. |
| `progress.completions_per_minute` | `AETHER_LMS_COMPLETIONS` | `30` | Requests to mark a lesson or topic complete, a minute per user. |

## Example

```php
// config/aether-lms.php
return [
    'features' => [
        'groups' => false,
    ],
    'enrollment' => [
        'login_url' => '/account/sign-in',
    ],
];
```
