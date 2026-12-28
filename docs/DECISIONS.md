# Decision log

The canonical record of **why** this repository is the way it is: the reasoning and the **rejected alternatives** behind decisions that have closed. It is the guard against silently relitigating a settled decision.

**Consult it before acting.** Before proposing a change, reopening a question, or picking an approach, check here first: the path under consideration may already be a decided-and-recorded one, or an explicitly rejected one. If it is, follow the record (or make the case to revisit it); do not quietly re-decide.

**When a seam closes, record the verdict in both places.** Capture the *what*, *why* and rejected alternatives **here** (the cross-ticket index) **and** in the GitHub issue's `## Decision` section (the per-ticket record), keeping the two in sync. This file does not replace the issue tracker, which stays the system of record for a single ticket's status.

See the [`design-decision-forks`](../.claude/rules/design-decision-forks.md) rule for how a fork is surfaced and driven to resolution before its verdict lands here.

## How to add an entry

Oldest first, one entry per closed decision, so **a new entry is appended to the end of the file**. Keep it terse; the issue carries the depth. Each entry is preceded by exactly one blank line, which `.claude/skills/decision-log/scripts/check-decision-log-order.mjs` enforces along with the date order. The file is marked `merge=union` in `.gitattributes`, so two branches that each append an entry merge without a conflict.

```markdown
## YYYY-MM-DD: <short decision title> (<#issue or area>)

**Decision.** <what was decided, in a sentence or two>

**Why.** <the reasoning that settled it>

**Rejected.** <the alternatives considered, and why each lost>

**Companion.** <link to the GitHub issue holding the full reasoning>
```

---

## 2026-10-14: Started from the add-on template (repository setup)

**Decision.** This repository started from `UAMS-Web/statamic-addon-template`. It starts with the template's copy of the synced files, which gets no updates until the repository is added to the sync in `UAMS-Web/uams-claude-skills`. It has no `LICENSE`, and `composer.json` has no `license` field.

**Why.** The template is itself a sync target (`UAMS-Web/uams-claude-skills#466`), so "Use this template" copies what its last sync left, and the first sync of the new repository brings those copies up to date. The license waits on the general decision from UAMS legal in `UAMS-Web/uams-statamic#261`.

**Rejected.** Copying a license from an existing add-on: legal has not decided which license applies.

**Companion.** `UAMS-Web/uams-statamic#261`.

## 2026-12-05: A template repository skips the wiki currency check (#134)

**Decision.** `publish-wiki.yml` runs `check-wiki-current.mjs` before publishing, except where `github.event.repository.is_template` is true.

**Why.** The template's `docs/wiki/` pages are skeletons that hold placeholder text on purpose, so the check would fail every publish there. A generated repository is not a template, so its copy of the workflow runs the check with no edit. If the field were ever absent from the event, the check would run, which fails the publish and leaves the wiki as it was.

**Rejected.** A condition on the repository name: a rename of the template's name through a generated repository's files could carry the skip into it. Filling in the skeletons so that they pass: the placeholder text is what an add-on replaces. Removing the step from the template's copy: the add-ons would not inherit it.

**Companion.** `UAMS-Web/statamic-addon-template#134`.

## 2026-12-14: The `statamic/cms` floor is `^6.43.2` (#197)

**Decision.** `composer.json` requires `statamic/cms` `^6.43.2`, as every repository of the organization does.

**Why.** `uams-web/patches-statamic-cms` pins an exact 6.43 release and the version in use is 6.43 or later. Under `^6.35`, only the `Compatibility (lowest statamic/cms)` job installed the older releases, resolving to the oldest one the constraint allowed; every other job and `composer.lock` ran 6.43.

**Rejected.** Keeping `^6.35`: it promised compatibility with 6.35 through 6.42, which only the lowest-version job installed and no site of the organization runs, while the patched and deployed releases are 6.43 or later.

**Companion.** `UAMS-Web/statamic-addon-template#197`.

## 2026-12-14: Pest also runs on Windows (#201)

**Decision.** The chain's `pest` job runs on `windows-latest` as well as `ubuntu-latest` (`windows-jobs: pest`). No job runs on macOS, and every other job stays on Linux. Add-ons already generated from the template keep their own workflow.

**Why.** Two failures of parallel Pest workers happen only on Windows (`UAMS-Web/aether-logo-list#89`, `UAMS-Web/aether-multisite-forms#126`), and Ubuntu cannot reproduce either.

**Rejected.** Linux only, which leaves both guards untested where they matter. Windows and macOS legs: no failure that only macOS shows is on record.

**Companion.** `UAMS-Web/statamic-addon-template#201`.

## 2026-12-23: The LMS is its own add-on, `aether-lms` (#1)

**Decision.** This repository is the home of the Statamic LMS: courses, lessons, topics, quizzes, enrollment, progress and certificates, replacing LearnDash (#18). It started from `UAMS-Web/statamic-addon-template` at `1c96701`, with no `LICENSE` yet, under the namespace `UAMSWeb\Aether\Lms` and the package `uams-web/aether-lms`.

**Why.** The capability is used by more than one site, so it needs a package a host can require, and every Aether add-on starts from the template so that its gate and tooling match the others.

**Rejected.** Building it inside a host site: a second site could not reuse it.

**Companion.** `UAMS-Web/aether-lms#18`.

## 2026-12-23: Quiz scoring comes from aether-form-settings, and learner state lives in database tables (#4)

**Decision.** The add-on requires `uams-web/aether-form-settings` and scores quizzes with its `QuizScorer` (`src/Scoring/QuizScorer.php` at `v0.7.1`), which already scores weighted and unweighted answers and applies a pass threshold. Enrollment, lesson completion and quiz attempts are stored in database tables (#7), not in Statamic entries. `config/aether-lms.php` carries one switch per feature, each on by default.

**Why.** The scorer covers what the LearnDash quizzes being replaced need, including an 80% pass threshold (#18), so writing a second one would duplicate it. Learner state is a row per user per course, lesson or attempt, written on every completion and read in aggregate for reporting, which a table serves and flat-file entries do not.

**Rejected.** A scorer of this add-on's own: a second implementation of the same rules. Learner state as Statamic entries or user data: one file per record, with no indexed query across learners for reporting.

**Companion.** `UAMS-Web/aether-lms#6`, `UAMS-Web/aether-lms#7`.

## 2026-12-23: The add-on is MIT licensed, ahead of UAMS legal's decision (#26)

**Decision.** `aether-lms` is MIT licensed: a `LICENSE` file with the MIT text, copyright 2026 UAMS Web Services (the `authors` entry in `composer.json`), and `"license": "MIT"` in `composer.json`. The README's License section names it and links the file, and `tests/Unit/ReadmeTest.php` and `tests/Unit/SubmissionReadinessTest.php` pin both.

**Why.** Josh ruled on 2026-12-23 that the Aether add-ons are MIT licensed, and a public package needs a declared license. The file can change if UAMS legal decides otherwise in `UAMS-Web/uams-statamic#261`, which no longer gates this.

**Rejected.** Waiting for UAMS legal before declaring a license.

**Companion.** `UAMS-Web/aether-sso#23`.

## 2026-12-23: The add-on serves the course blueprints, and a command creates the collections (#5)

**Decision.** The blueprints of `lms_courses`, `lms_lessons` and `lms_topics` ship in `resources/collection-blueprints` and are served under each collection's own namespace. The collections are created in the site's content by `php artisan aether-lms:install-collections`, which creates only the missing ones. Lesson order is the course's `lessons` field, and topic order is the lesson's `topics` field. The development install requires `uams-web/patches-statamic-cms` for `statamic-blueprint-namespace-slash.patch`, without which Statamic 6.43 cannot read a blueprint served this way.

**Why.** A Stache store reads one directory, so an add-on cannot serve a collection from its own folder. Serving the blueprints keeps their handles and fields in this repository while the site owns the collection and its entries.

**Rejected.** Saving the collections when the add-on boots: that writes into a deployed site's content on every environment. Registering them in memory on every request: no Statamic API offers that to an add-on, since the store reads only the content directory. Ordering lessons by a `sort` value on each lesson: the course would not show its own order.

**Companion.** `UAMS-Web/aether-knowledge-base`, which serves its blueprints the same way.

## 2026-12-24: Learner records are written once through one repository, and their tables load whatever the feature switches say (#7)

**Decision.** `lms_enrollments`, `lms_progress` and `lms_quiz_attempts` store a learner and an entry by their Statamic ids, as strings. `LearnerRecords` is the only reader and writer. An enrollment and a completion are written with an insert that the table's unique pair turns into a no-op, and the event fires only when the insert wrote a row, so a repeat, or two requests making the same call at once, leaves one row and one event. Ids compare case-sensitively: on MySQL and MariaDB, whose default collation ignores case, the id columns take `utf8mb4_bin`. A course completes by setting `completed_at` only where it is still empty, with the same rule for its event. `QuizPassed` fires only for a pass that no review can still overturn. The provider loads the migrations whatever the feature switches say. CI runs the record tests on MySQL and PostgreSQL as well as SQLite.

**Why.** A site's users may live in files with string ids, so no database foreign key can reach them. Insert-or-ignore keeps the once-only rule in the database, where concurrent requests cannot race past it. Loading the migrations regardless means switching a feature off never leaves its rows without a schema.

**Rejected.** Reading first and inserting when absent: two requests can both read nothing and both insert or both fire. Database foreign keys to a users table: file-based users have none. Loading the migrations only with their feature on: `php artisan migrate:fresh` on a site with one switched off would rebuild the database without that feature's tables, losing its rows.

## 2026-12-24: A middleware guards lesson and topic pages before they render, and marks them uncacheable (#8)

**Decision.** The add-on pushes `EnrollmentGuard` onto Statamic's `statamic.web` middleware group. It resolves the requested entry, and for a lesson or topic of a `free` or `closed` course answers a user who is neither enrolled nor staff with the explanation page, status 403, before the lesson renders. Every lesson or topic response of such a course, and the course's own page, carries `X-Statamic-Uncacheable` and `Cache-Control: private, no-store`, and saving a course removes its lessons' and topics' pages from the static cache. A lesson or topic whose lesson or course is missing or not live is not found, and so is a draft one to anyone but staff. A structure page is unwrapped to its entry, and a localization is resolved to the course it localizes, whose access mode it inherits and against which an enrollment is recorded. A course naming no access mode is `open`, as the blueprint's default is; a mode the add-on does not know is `closed`. Enrolling is a `POST` action route in the `web` group, so the framework's CSRF check guards it, rate limited per user or per address.

**Why.** The guard has to run before the content renders, on the lesson's and topic's own pages, without the site configuring anything per entry. Content printed elsewhere (another page's `collection` or `nav` tag, the APIs, search) is outside it, and the README names those. Statamic's static cache stores a page once and serves it to everyone, so a page shown to one enrolled learner must never be stored. An unknown or orphaned state is refused rather than shown, because nothing in it says who may see the content.

**Rejected.** A Statamic content protector: it needs a scheme set on each entry or as the site's default, so a lesson saved without one would be shown to anyone. Checking access in the lesson template: a site's own template could leave the check out, and the content would already have rendered. Treating a lesson whose course is unpublished as open: publishing order would decide who sees paid content. Placing the guard ahead of the static cache: an addon can only append to `statamic.web`, after the cache, so a stale entry is removed on the course's save instead.

## 2026-12-24: A course's lesson order is the origin course's, and a lesson listed twice fails to save (#29)

**Decision.** Decided on #29 on 2026-12-23 and recorded here when it was built. On a multi-site install the origin course's `lessons` list is the one order. `CourseOutline` finds a lesson by its origin's id in that list and returns each neighbor, and a lesson's course or a topic's lesson, as its localization in the asking entry's site, or as the origin entry where that site has none. A course listing one lesson twice fails validation (`DistinctLessons` on the blueprint's `lessons` field); in a list that holds a repeat anyway, from an import or the API, only its first place counts, so stepping never loops.

**Why.** Nothing recorded needs a site to sequence a course differently, and one shared order spares editors a re-order on every site. Position alone cannot say which of two places a learner is at, so a repeat is refused rather than interpreted.

**Rejected.** A per-site order: it needs the field localizable, lets each site's list drift, and costs every site a re-order. Accepting a repeat and choosing an occurrence when navigating. If a site later needs its own sequence, that is a new decision with the per-site order's cost.

## 2026-12-24: A certificate is a stored PDF rendered by a headless browser through Browsershot (#11)

<!-- cspell:ignore dompdf -->

**Decision.** Josh chose on 2026-12-24 that a certificate is rendered from an HTML template to a PDF by a headless browser through `spatie/browsershot`, and the file is stored. `spatie/browsershot` and a headless browser are approved for the issuing ticket only, installed in the builder's own working copy. Every environment that issues certificates needs Node, Puppeteer and a browser binary.

**Why.** Of the three options measured, only a Chromium render gives a PDF that meets the accessibility criterion: tagged (Document, H1, P), language set, title shown, one page and text in reading order. Storing the file lets a certificate be emailed and re-issued.

**Rejected.** A server-rendered PDF from `dompdf/dompdf`: its PDF has a title but no structure tags and no language, so it cannot meet the accessibility criterion without a different library, and its template needed height tuning to stay on one page. A printable page the learner saves as PDF: accessible and dependency-free in Chromium browsers, but nothing is stored, so a certificate cannot be emailed or re-issued, and the file depends on each learner's browser and print settings.

**Measured.** On 2026-12-24 on Windows 11 with PHP 8.4.27, one template, a 61-character name and a 166-character course title. `dompdf/dompdf` 3.1.6 gave a title only (no tags, no language) in 0.7 s, with 11 MB of `vendor` and no binary. A page saved from Chrome or Edge 159 and Browsershot 5.5.5 each gave a tagged PDF with language `en`, the title shown, one page and text in order, at 59 KB; Browsershot took 1.3 s. Browsershot needs Node (22 there), Puppeteer (33 MB) and a browser: the 293 MB headless shell, or 975 MB for the default install of both builds. The sample files stayed in the research working copy, not in the repository.

**Residual.** Not measured: PDF/UA validation (no Java on that machine), a screen reader pass, browser sizes and shared libraries on Linux, and Firefox or Safari. "Accessible" here means tagged, titled, language set and in reading order.

## 2026-12-24: A certificate is issued on completion and rendered to PDF on its first download (#12)

<!-- cspell:ignore Crockford -->

**Decision.** Completing a course whose published `lms_certificates` template names it writes one `lms_certificate_issued` row through `CertificateIssuer`, with an insert the learner and course pair turns into a no-op, so `CertificateIssued` fires once. The row keeps the learner's name (their email address when they have none), the course title and the completion date as they were, and a 12-character Crockford base 32 code. The PDF is rendered by `BrowsershotRenderer` the first time its learner or staff download it, stored on `certificates.disk`, and served from there after. A render that fails answers 503 and logs the code. The logo field is added to the blueprint at runtime, only when a container is configured or the site has exactly one. `puppeteer` is a pinned development dependency, and a CI job renders a real certificate and checks it is tagged, has its language set and shows its title. The `lms_certificate` tag gives a learner their download link, and issues a certificate missing for a completed enrollment. A failure to issue is logged, never thrown, and the first render of each certificate runs under a cache lock.

**Why.** Rendering at completion would put a browser launch (1.3 s in the #11 measurement) and a failure mode into the request that completes the last lesson, and a failure there would either break completion or leave no certificate; issuing the row first keeps completion fast and the certificate safe, and the first download renders it. Keeping the values as issued makes a stored PDF and its verification page agree, however the course or user is renamed later. An assets field must name its container when a site has several, and the add-on cannot know them. Josh chose the pinned devDependency (2026-12-24) so CI proves the accessibility bar on every pull request. Without a tag nothing on a page would give a learner their code; the dashboard is #13.

**Rejected.** Rendering in the completion listener, synchronously or queued: the first slows or breaks completion, the second depends on a queue worker every site may not run. Reading the name and title at render time: a certificate would change with the record. A logo field in the YAML naming no container: it throws on any site with more than one. Installing Puppeteer in CI without saving it, or faking the renderer only: the first floats the version, the second never checks a real PDF.

## 2026-12-24: A certificate's date prints in a configured timezone and the completed localization's language, both kept at issue (#56, #58)

**Decision.** Josh chose on 2026-12-24 (#56) that a certificate prints its completion date in one timezone named in the host's configuration, `certificates.timezone`, and in the language of the course localization the learner completed, falling back to the origin course's site language when that localization's site names none. #58 builds it: `CertificateIssuer` keeps the language and the zone on the `lms_certificate_issued` row when it issues, and `CertificateDocument` prints the date from those, so the PDF, the verification page and the learner's tag agree. The localization is the course's live localization in the site of the page the complete or quiz form was sent from, found by that page's address as Statamic's own form controller finds a form's site, since action routes are served in the default site whatever page sent them. A certificate issued later, by the `lms_certificate` or `lms_dashboard` tag finding one missing, has no such page and takes the origin course's language. An empty setting uses the application's timezone; a value PHP does not accept as a timezone (an alias such as `US/Central` is accepted wherever the server's timezone database holds it) is logged and the application's zone used. A row issued before the columns existed has neither and prints as it did: in the application's timezone and its course's site language.

**Why.** A certificate is an institutional record and a stored file, so its date should not depend on the server's zone, and a learner who completed a French localization should get a French certificate. Keeping both on the row means a certificate whose PDF was rendered under one setting never disagrees with its verification page after the setting changes.

**Rejected.** The application's timezone (an evening completion prints the next day when the application runs in UTC); the learner's timezone (it needs a stored learner zone, and a certificate date that can change with learner data); the origin's language (a learner who completed a French localization gets another language's certificate). Reading the setting at render time rather than keeping it: a certificate rendered before a change would disagree with its verification page after it. Refusing to issue on a mistyped zone: a setting error would stop every certificate.

## 2026-12-28: An `open` course enrolls nobody through a user group (#87)

**Decision.** Josh chose on 2026-12-28 that a user group on an `open` course enrolls none of its members: `recordGroupEnrollment()` checks the course's mode. Enrollments already written stay as records and can still complete the course. #89 builds it and carries the wiki text.

**Why.** The README and the `aether-lms:enroll-groups` command already say the field enrolls members of a `free` or `closed` course, and a course that some learners need to complete can be set to `free`. Keeping the written enrollments means no learner loses something already granted. How many exist on `open` courses has not been measured.

**Rejected.** A group on an `open` course enrolling its members: certificates there would be issued to group members only, and the command, the README and the wiki would all change. Stopping the written enrollments from counting: it takes back something already granted.

**Companion.** `UAMS-Web/aether-lms#87`.
