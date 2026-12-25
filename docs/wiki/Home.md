Aether LMS adds courses, lessons, topics and quizzes to a Statamic site. It enrolls users, records each learner's progress and quiz attempts, gates lessons by access mode and order, and issues certificates. It is the Statamic replacement for LearnDash on UAMS sites.

This wiki holds the walkthrough, the task guides, troubleshooting and the reference. The [README](https://github.com/UAMS-Web/aether-lms#readme) keeps the overview, the requirements and installation.

## Getting started

- [Installation (README)](https://github.com/UAMS-Web/aether-lms#installation): add the package to a Statamic install.
- [Your first course](Your-first-course.md): from an empty site to a learner completing a course.

## Guides

- [Enrolling a user group](Enrolling-a-user-group.md): give every member of a Statamic user group a course, and fill in their enrollments.
- [Opening lessons in order](Opening-lessons-in-order.md): lock each lesson until the ones before it are complete, and complete a lesson by passing its quiz.
- [Adding course blocks to a page](Adding-course-blocks-to-a-page.md): place a course list or a learner's progress with the page builder.
- [Issuing certificates](Issuing-certificates.md): give a course a certificate template, and let learners download and anyone verify the PDF.
- [Reviewing learners and quiz results](Reviewing-learners-and-quiz-results.md): read and export a course's learners in the Control Panel, and mark quiz answers that wait for a person.

## Troubleshooting

- [Troubleshooting](Troubleshooting.md): one entry per symptom, with its cause and fix.

## Reference

- [Configuration](Configuration.md): the feature switches, the rate limits and the certificate settings.
- [Tags](Tags.md): `lms_enroll`, `lms_complete`, `lms_progress`, `lms_quiz`, `lms_course_list`, `lms_course_progress`, `lms_certificate`, `lms_dashboard`, `lms_outline` and `lms_styles`.
- [Commands, routes and events](Commands-routes-and-events.md): the Artisan commands, the routes the controls post to, the database tables and the events.

## Project

- [Project](Project.md): where the add-on is developed and how to report a problem.
