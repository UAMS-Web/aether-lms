Lock each lesson of a course until the learner has completed every lesson before it, and complete a lesson by passing its quiz.

## Lock lessons in order

1. Open the course under **Courses**, switch on **Linear progression**, and save.
2. A learner who opens a later lesson now sees a locked page, with a 403 status, naming the first earlier lesson they have not completed and linking to it. A topic is locked with its lesson.
3. Until it opens, the lesson's completion control is refused and its quizzes refuse a submission.

Staff are never locked out. In an `open` course a visitor, who has completed nothing, can open only the first lesson; a `free` or `closed` course opens no lesson to a visitor. The lock applies in every access mode, including `open`, and with the `enrollment` switch off.

## Complete a lesson by passing its quiz

1. Under **Quizzes**, create a quiz, set its **Belongs to** field to the lesson, give it a pass mark as a percentage, and add its questions.
2. The add-on's lesson template draws the quiz by itself. On a site with its own lesson template, put the quiz on the lesson page:

   ```antlers
   {{ lms_quiz quiz="<quiz id>" }}
   ```

3. The lesson can no longer be completed by hand: its `{{ lms_complete }}` control says `Pass the quiz to complete this lesson.` A learner who passes every live quiz the lesson owns completes the lesson, and in a linear course that opens the next one.

An attempt that waits for a person to review a free-text answer counts as not passed. A quiz with an attempt limit refuses a submission once the learner has used them all.

## When a lesson is removed

If an editor unpublishes a course's last unfinished lesson, or takes it off the course's *Lessons* list, a learner who finished the rest has their enrollment completed the next time they open the course, one of its lessons, or a page showing their progress.

## Reference

- [Tags](Tags.md): `lms_complete`, `lms_progress` and `lms_quiz`.
- [Configuration](Configuration.md): the `progress` and `quizzes` switches, and the rate limits.
