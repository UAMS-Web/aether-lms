<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Aether LMS
|--------------------------------------------------------------------------
|
| Statamic merges this file into the application's config under the add-on's
| handle (the package name without its vendor: `aether-lms`), so
| `config('aether-lms.features.quizzes')` reads it. The host publishes it to
| its own `config/` directory with:
|
|     php artisan vendor:publish --tag=aether-lms-config
|
*/

return [

    /*
    |--------------------------------------------------------------------------
    | Features
    |--------------------------------------------------------------------------
    |
    | One switch per feature, each on by default. Turning one off disables
    | that feature alone. A switch missing from a published copy of this file
    | counts as on. Each switch names the ticket that builds what it turns
    | off; a switch whose ticket is still open turns off nothing yet.
    |
    | structure     Course, lesson and topic collections and their
    |               blueprints (#5).
    |
    | quizzes       Quiz entries scored by aether-form-settings, and quiz
    |               attempts (#6, #10).
    |
    | enrollment    Enrolling a signed-in user in a course according to its
    |               access mode (#8).
    |
    | progress      Lesson completion and gating the next lesson on a passed
    |               quiz (#9).
    |
    | certificates  Issuing a certificate when a learner completes a course
    |               (#12).
    |
    | dashboard     The learner dashboard of enrolled courses, progress and
    |               certificates (#13).
    |
    | groups        Enrolling a cohort through a Statamic user group (#14).
    |
    | reporting     Staff reporting on enrollment, progress and quiz results
    |               (#15).
    |
    | blocks        Course list and course progress blocks for the page
    |               builder (#16). Turning it off removes them from the
    |               picker; a page that stored one renders nothing in
    |               its place.
    |
    | Each takes true or false, and reads the environment variable named
    | beside it.
    |
    */

    'features' => [
        'structure' => (bool) env('AETHER_LMS_STRUCTURE', true),
        'quizzes' => (bool) env('AETHER_LMS_QUIZZES', true),
        'enrollment' => (bool) env('AETHER_LMS_ENROLLMENT', true),
        'progress' => (bool) env('AETHER_LMS_PROGRESS', true),
        'certificates' => (bool) env('AETHER_LMS_CERTIFICATES', true),
        'dashboard' => (bool) env('AETHER_LMS_DASHBOARD', true),
        'groups' => (bool) env('AETHER_LMS_GROUPS', true),
        'reporting' => (bool) env('AETHER_LMS_REPORTING', true),
        'blocks' => (bool) env('AETHER_LMS_BLOCKS', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Enrollment
    |--------------------------------------------------------------------------
    |
    | login_url            Where a visitor is sent to sign in before enrolling.
    |                      The site's front-end accounts serve it; the add-on
    |                      has no login page. The add-on appends `redirect`,
    |                      the path of the course to come back to.
    |
    | attempts_per_minute  How many enroll requests one user, or one address
    |                      for a visitor, may make in a minute.
    |
    */

    'enrollment' => [
        'login_url' => env('AETHER_LMS_LOGIN_URL', '/login'),
        'attempts_per_minute' => (int) env('AETHER_LMS_ENROLL_ATTEMPTS', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Quizzes
    |--------------------------------------------------------------------------
    |
    | submissions_per_minute  How many quiz submissions one user may make in a
    |                         minute, across every quiz.
    |
    */

    'quizzes' => [
        'submissions_per_minute' => (int) env('AETHER_LMS_QUIZ_SUBMISSIONS', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Progress
    |--------------------------------------------------------------------------
    |
    | completions_per_minute  How many requests to mark a lesson or topic
    |                         complete one user may make in a minute.
    |
    */

    'progress' => [
        'completions_per_minute' => (int) env('AETHER_LMS_COMPLETIONS', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Views
    |--------------------------------------------------------------------------
    |
    | stylesheet  Whether the add-on's page views link its stylesheet, served at
    |             /!/aether-lms/assets/lms.css. Set it to false when the site
    |             builds resources/css/lms.css into its own styles.
    |
    | layout      The site layout the locked and not-enrolled pages are drawn
    |             in. Where the site has no view of that name, each is drawn as
    |             a document of its own.
    |
    */

    'views' => [
        'stylesheet' => (bool) env('AETHER_LMS_STYLESHEET', true),
        'layout' => env('AETHER_LMS_LAYOUT', 'layout'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Certificates
    |--------------------------------------------------------------------------
    |
    | A certificate is rendered to PDF by a headless Chromium through
    | spatie/browsershot the first time its learner downloads it, then stored.
    | The server needs Node, the `puppeteer` npm package and a browser; the
    | browsershot settings say where each is when Browsershot does not find it
    | on its own.
    |
    | disk                 The filesystem disk the PDFs are stored on. Keep it
    |                      private: the download route checks who asks.
    |
    | date_format          How the completion date is printed, as a PHP date
    |                      format, with the month in the certificate's language:
    |                      that of the course localization the learner
    |                      completed, or the origin course's.
    |
    | timezone             The timezone the completion date is printed in, such
    |                      as America/Chicago. Empty uses the application's
    |                      timezone. Each certificate keeps the zone it was
    |                      issued in, so changing this alters new certificates
    |                      only.
    |
    | logo_container       The asset container a template's logo is picked
    |                      from. Empty uses the site's only container; a site
    |                      with several and none named here gets no logo field.
    |
    | requests_per_minute  How many verification and download requests one
    |                      user, or one address for a visitor, may make in a
    |                      minute.
    |
    | browsershot          node_binary, npm_binary: the Node and npm commands.
    |                      node_modules_path: the `node_modules` directory
    |                      holding puppeteer. chrome_path: the browser to run.
    |                      timeout: seconds before a render gives up.
    |                      no_sandbox: run Chromium without its sandbox, which
    |                      some containers need.
    |
    */

    'certificates' => [
        'disk' => env('AETHER_LMS_CERTIFICATE_DISK', 'local'),
        'date_format' => env('AETHER_LMS_CERTIFICATE_DATE_FORMAT', 'F j, Y'),
        'timezone' => env('AETHER_LMS_CERTIFICATE_TIMEZONE'),
        'logo_container' => env('AETHER_LMS_CERTIFICATE_LOGO_CONTAINER'),
        'requests_per_minute' => (int) env('AETHER_LMS_CERTIFICATE_REQUESTS', 30),
        'browsershot' => [
            'node_binary' => env('AETHER_LMS_NODE_BINARY'),
            'npm_binary' => env('AETHER_LMS_NPM_BINARY'),
            'node_modules_path' => env('AETHER_LMS_NODE_MODULES_PATH'),
            'chrome_path' => env('AETHER_LMS_CHROME_PATH'),
            'timeout' => (int) env('AETHER_LMS_CERTIFICATE_TIMEOUT', 60),
            'no_sandbox' => (bool) env('AETHER_LMS_CHROME_NO_SANDBOX', false),
        ],
    ],

];
