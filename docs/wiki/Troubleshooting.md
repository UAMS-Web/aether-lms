One entry per symptom, as you meet it: the message or behavior, its cause, and the fix.

- [A course's entry form has no fields, or the blueprint is not found](#a-courses-entry-form-has-no-fields-or-the-blueprint-is-not-found)
- [A lesson shows "enrollment required" with a 403](#a-lesson-shows-enrollment-required-with-a-403)
- [A lesson shows a locked page naming another lesson](#a-lesson-shows-a-locked-page-naming-another-lesson)
- [A tag renders nothing](#a-tag-renders-nothing)
- [A button answers 419 Page Expired](#a-button-answers-419-page-expired)
- [A button answers 429 Too Many Requests](#a-button-answers-429-too-many-requests)
- [A certificate download says it could not be prepared](#a-certificate-download-says-it-could-not-be-prepared)
- [Completing a course issues no certificate](#completing-a-course-issues-no-certificate)
- [Fixed](#fixed)

## A course's entry form has no fields, or the blueprint is not found

On Statamic 6.43 or 6.44, opening the **Courses**, **Lessons**, **Topics** or **Quizzes** collection in the Control Panel fails while it lists the collection's blueprints, and the log holds:

```text
local.ERROR: Undefined array key 0
```

**Cause:** those releases look a blueprint served from an add-on up under the wrong namespace form.

**Fix:** upgrade to Statamic 6.45.0, which carries the fix, or apply `statamic-blueprint-namespace-slash.patch` from [`uams-web/patches-statamic-cms`](https://github.com/UAMS-Web/patches-statamic-cms) in the site.

## A lesson shows "enrollment required" with a 403

The page title ends in `: enrollment required`, and the page says `Sign in and enroll in the course to view its lessons and topics.` to a visitor, `Enroll in the course to view its lessons and topics.` to a signed-in user, or, for a `closed` course, `Only learners enrolled by staff can view this course.`

**Cause:** the course's access mode is `free` or `closed`, and the user is not enrolled, not in one of its user groups, and not staff.

**Fix:** enroll the user. On a `free` course they enroll themselves with the course page's `{{ lms_enroll }}` button. On a `closed` course add them to a group the course names; see [Enrolling a user group](Enrolling-a-user-group.md). Staff are super users and users who may view `lms_courses` entries in the Control Panel.

## A lesson shows a locked page naming another lesson

The page says the course opens its lessons in order and names a lesson to finish first, with a 403 status.

**Cause:** the course has **Linear progression** on, and the user has not completed every lesson before this one.

**Fix:** complete the lesson it names. If that lesson owns a quiz, pass the quiz. See [Opening lessons in order](Opening-lessons-in-order.md).

## A tag renders nothing

`{{ lms_enroll }}`, `{{ lms_complete }}`, `{{ lms_progress }}` or `{{ lms_quiz }}` leaves no markup on the page.

**Cause:** one of these:

- the tag's feature is switched off (see [Configuration](Configuration.md));
- the page, or the `course`, `entry` or `quiz` parameter, is not a published course, lesson, topic or quiz;
- the lesson's course, or the quiz's owner, is missing or unpublished.

**Fix:** check the switch, then pass the id of a published entry, or put the tag on that entry's own page.

## A button answers 419 Page Expired

**Cause:** the enroll, completion and quiz routes check the session's CSRF token, and the form that posted had none, or a page served from the static cache carried an old one.

**Fix:** keep `@csrf` (or `{{ csrf_field }}`) in a copied view, and wrap a control on a cached page in `{{ nocache }}...{{ /nocache }}`.

## A button answers 429 Too Many Requests

**Cause:** the user made more requests in a minute than the route allows.

**Fix:** raise `enrollment.attempts_per_minute`, `quizzes.submissions_per_minute` or `progress.completions_per_minute`; see [Configuration](Configuration.md).

## A certificate download says it could not be prepared

The download answers 503 with `Your certificate for <course> could not be prepared`, and the log holds `Aether LMS could not render a certificate.` with the certificate's `code` and an `error` such as:

```text
Browsershot could not render the certificate: Error: Could not find chrome-headless-shell (ver. 160.0.8195.19).
```

**Cause:** the server is missing something Browsershot needs to render the PDF: Node, the `puppeteer` npm package, or the browser, or Chromium cannot start its sandbox. The certificate itself is issued; only its PDF is missing.

**Fix:** in the site's root, run `npm install puppeteer` and `npx puppeteer browsers install chrome-headless-shell`. Where Node, npm, `node_modules` or the browser live elsewhere, name them in `certificates.browsershot` (see [Configuration](Configuration.md#certificates)). An error naming `No usable sandbox!` needs `AETHER_LMS_CHROME_NO_SANDBOX=true`. The learner's next download renders it.

## Completing a course issues no certificate

The learner completes the course, but `lms_certificate_issued` has no row for them, so there is nothing to download.

**Cause:** the course's access mode is `open`, so the learner has no enrollment to complete, no published entry in `lms_certificates` names the course in its **Course** field, `features.certificates` or `features.structure` is off, or the learner's user record no longer exists, which the log reports as `Aether LMS issued no certificate: the learner could not be found.` When issuing itself failed, the log holds `Aether LMS could not issue a certificate.` with the `user_id`, `course_id` and `error`; the course is still recorded as complete.

**Fix:** set an `open` course to `free` or `closed` and have the learner enroll, publish a template naming the course, or fix what the logged error names. The learner is issued the certificate the next time they open a page showing `{{ lms_certificate }}`.

## Fixed

Problems fixed in a release stay here, with the release that fixed them, instead of being deleted.

### A typed character shows as something else in the Course List block

An ampersand, a quotation mark or an angle bracket in the block's description was read as markup.

**Fixed in v0.3.1:** the description prints as typed.

### A new entry's form fails with `Collection [lms_courses] not found`

A form with a page builder field failed on a site that had not run `aether-lms:install-collections`.

**Fixed in v0.3.0:** the course blocks are offered only once the collections exist.

### Two quizzes on one page share their field ids

Selecting a question's label in the second quiz could move to the first.

**Fixed in v0.3.0:** each quiz's fields have their own ids.
