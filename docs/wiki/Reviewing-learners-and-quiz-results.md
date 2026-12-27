Staff see who is enrolled in a course, how far each learner has got and how they scored, download that as a spreadsheet, and mark the quiz answers that wait for a person. All of it is in the Control Panel under **Tools**, **LMS reports**.

**Note:** run `php artisan migrate` after upgrading from a version before v0.3.0. Recording a mark writes the review columns v0.3.0 added to `lms_quiz_attempts`.

## Who can open the reports

A super user, and any user whose role has the **View LMS reports** permission (under **Aether LMS** in a role's permissions). Anyone else gets 403. While the `reporting` or `structure` switch is off, the pages answer 404 and the permission and the link are not offered.

## Read a course's report

1. Open **Tools**, **LMS reports**.
2. Choose a course and select **Show**.

The report lists every learner enrolled in the course, 50 to a page, oldest enrollment first:

| Column | Holds |
| --- | --- |
| Learner, Email | The learner's name and email, or their user id when the account is gone. |
| Enrolled | The date they enrolled. |
| Progress | The share of the course's live lessons they have completed. |
| Best quiz | Their highest percentage on any quiz in the course (on the course, its lessons or its topics). An attempt still waiting for a mark is left out. |
| Completed | The date they completed the course, if they have. |

**Download as CSV** sends the whole report with the same columns. It is written a few hundred learners at a time, so a course of thousands downloads without exhausting memory. A value that starts with `=`, `+`, `-`, `@` or a tab gets a leading apostrophe, so a spreadsheet shows it as text and never runs it as a formula. The export holds only the columns above, and no password or token.

## Mark quiz answers

A quiz with a free-text question records each attempt as pending review: it neither passes nor completes its lesson until a person marks it.

1. On **LMS reports**, select **Quiz attempts to review**.
2. Each attempt shows the quiz, the learner, what they submitted, the percentage their choice questions scored, and the quiz's pass mark.
3. Enter a mark from 0 to 100 and select **Record mark**.

The mark becomes the attempt's percentage. It passes when it meets the quiz's **Pass mark**, as a scored attempt does; a quiz with no pass mark is never passed. A pass completes the lesson or topic once every quiz on it is passed, and with it the course and its certificate, exactly as passing a choice-only quiz does. The attempt records who marked it and when. An attempt can be marked once.

## Reference

- [Configuration](Configuration.md): `features.reporting`.
- [Commands, routes and events](Commands-routes-and-events.md): the Control Panel routes and the `lms_quiz_attempts` columns.
- [Opening lessons in order](Opening-lessons-in-order.md): how passing a quiz completes a lesson.
