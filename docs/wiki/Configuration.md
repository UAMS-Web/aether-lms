The add-on's settings: one switch per feature, and the rate limits on the controls learners post. Publish the file to the site's `config/` directory to change it, or set the environment variable named beside each key:

```bash
php artisan vendor:publish --tag=aether-lms-config
```

## Feature switches

Each switch is on by default, and a switch missing from a published copy counts as on. Turning one off disables that feature alone, except `features.structure`, which every other feature but enrollment and groups needs.

| Key | Environment variable | Effect when off |
| --- | --- | --- |
| `features.structure` | `AETHER_LMS_STRUCTURE` | The course, lesson, topic, quiz and certificate blueprints are not served, `aether-lms:install-collections` refuses to run, the page builder blocks are withdrawn, progress stops, and so do quizzes: `lms_quiz` renders nothing and the quiz route answers 404. `lms_dashboard`, `lms_outline` and `lms_certificate` render nothing, no certificate is issued, and the certificate routes and the **LMS reports** pages answer 404. |
| `features.quizzes` | `AETHER_LMS_QUIZZES` | The quiz blueprint is not served, `aether-lms:install-collections` skips `lms_quizzes`, `lms_quiz` renders nothing, the quiz route answers 404, and a lesson with a quiz can be completed by hand. |
| `features.enrollment` | `AETHER_LMS_ENROLLMENT` | Every course's lessons and topics can be viewed by anyone, `lms_enroll` renders nothing, the enroll route answers 404, and `aether-lms:enroll-groups` refuses to run. Completing a lesson and taking a quiz in a `free` or `closed` course still need an enrollment, a group membership or staff. Linear progression still locks lessons. |
| `features.progress` | `AETHER_LMS_PROGRESS` | `lms_complete` and `lms_progress` render nothing, the completion route answers 404, and no lesson is locked. |
| `features.groups` | `AETHER_LMS_GROUPS` | A course's **User groups** field is ignored, and `aether-lms:enroll-groups` refuses to run. |
| `features.certificates` | `AETHER_LMS_CERTIFICATES` | The certificate blueprint is not served, `aether-lms:install-collections` skips `lms_certificates`, completing a course issues no certificate, and the verification and download routes answer 404. Certificates already issued stay in their table. |
| `features.dashboard` | `AETHER_LMS_DASHBOARD` | `lms_dashboard` renders nothing. |
| `features.reporting` | `AETHER_LMS_REPORTING` | The **LMS reports** pages answer 404, and the **View LMS reports** permission and the **Tools** link are not offered. See [Reviewing learners and quiz results](Reviewing-learners-and-quiz-results.md). |
| `features.blocks` | `AETHER_LMS_BLOCKS` | The Course List and Course Progress blocks leave the page builder picker, and a page that stored one renders nothing in its place. With the switch on, the blocks are offered only once the collections are installed (`aether-lms:install-collections`). To take one block out of the picker alone, list its handle in the page builder's `blocks.disabled` config; a page that already holds it keeps drawing it. |

## Enrollment and rate limits

| Key | Environment variable | Default | Effect |
| --- | --- | --- | --- |
| `enrollment.login_url` | `AETHER_LMS_LOGIN_URL` | `/login` | Where a visitor is sent to sign in. The add-on has no sign-in page of its own, and appends `redirect`, the path to come back to. In v0.3.1 the link `lms_quiz` shows has no `redirect`. |
| `enrollment.attempts_per_minute` | `AETHER_LMS_ENROLL_ATTEMPTS` | `10` | Enroll requests a minute, per user, or per address for a visitor. |
| `quizzes.submissions_per_minute` | `AETHER_LMS_QUIZ_SUBMISSIONS` | `10` | Quiz submissions a minute, per user, or per address for a visitor, across every quiz. |
| `progress.completions_per_minute` | `AETHER_LMS_COMPLETIONS` | `30` | Requests to mark a lesson or topic complete, a minute, per user, or per address for a visitor. |
| `certificates.requests_per_minute` | `AETHER_LMS_CERTIFICATE_REQUESTS` | `30` | Certificate verification and download requests a minute, per user, or per address for a visitor. |

## Views

| Key | Environment variable | Default | Effect |
| --- | --- | --- | --- |
| `views.stylesheet` | `AETHER_LMS_STYLESHEET` | `true` | Whether the add-on's page templates link its stylesheet. Turn it off when the site builds `resources/css/lms.css` into its own styles. |
| `views.layout` | `AETHER_LMS_LAYOUT` | `layout` | The site layout the locked and not-enrolled pages are drawn in. Where the site has no view of that name, each page is drawn as a document of its own. |

## Certificates

| Key | Environment variable | Default | Effect |
| --- | --- | --- | --- |
| `certificates.disk` | `AETHER_LMS_CERTIFICATE_DISK` | `local` | The filesystem disk rendered PDFs are stored on, under `aether-lms/certificates/`. Keep it private: the download route checks who asks, and a public disk would not. |
| `certificates.date_format` | `AETHER_LMS_CERTIFICATE_DATE_FORMAT` | `F j, Y` | The PHP date format of `{completion_date}`, with the month in the certificate's language: that of the course localization the learner completed, or the origin course's when that localization's site names none. |
| `certificates.timezone` | `AETHER_LMS_CERTIFICATE_TIMEZONE` | empty (the application's timezone) | The timezone `{completion_date}` is printed in, for example `America/Chicago`. A value PHP does not know as a timezone is logged as a warning and the application's timezone used. Each certificate keeps the zone it was issued in, so a change alters new certificates only. |
| `certificates.logo_container` | `AETHER_LMS_CERTIFICATE_LOGO_CONTAINER` | empty | The asset container a template's logo is picked from. Empty uses the site's only container; a site with several and none named gets no logo field. |
| `certificates.browsershot.node_binary` | `AETHER_LMS_NODE_BINARY` | empty | The Node command, when Browsershot does not find `node` on its own. |
| `certificates.browsershot.npm_binary` | `AETHER_LMS_NPM_BINARY` | empty | The npm command, likewise. |
| `certificates.browsershot.node_modules_path` | `AETHER_LMS_NODE_MODULES_PATH` | empty | The `node_modules` directory holding `puppeteer`, when it is not the site's own. |
| `certificates.browsershot.chrome_path` | `AETHER_LMS_CHROME_PATH` | empty | The browser to run, in place of the `chrome-headless-shell` Puppeteer installed. |
| `certificates.browsershot.timeout` | `AETHER_LMS_CERTIFICATE_TIMEOUT` | `60` | Seconds before a render gives up. |
| `certificates.browsershot.no_sandbox` | `AETHER_LMS_CHROME_NO_SANDBOX` | `false` | Runs Chromium without its sandbox, which some containers need. Leave it off where the sandbox runs. |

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
