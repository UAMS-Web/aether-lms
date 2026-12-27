Give everyone in a Statamic user group a course, including people added to the group later, without each of them enrolling.

A group enrolls its members in a `free` or `closed` course. An `open` course needs no enrollment to view, and `aether-lms:enroll-groups` skips it. In v0.3.1 a group on one still has an effect: a member who completes a lesson or submits a quiz there gets an enrollment recorded, so the course can be completed and can issue them a certificate.

## Steps

1. In the Control Panel, under *Users*, *Groups*, create the group if it does not exist, and add its members.
2. Open the course under **Courses**, pick the group in its **User groups** field, and save. A course can name more than one group.
3. A member now opens the course's lessons and topics without enrolling. Their enrollment is recorded the first time they open a lesson or topic, complete one, or submit one of the course's quizzes.
4. To record an enrollment straight away for every current member, for reports that read enrollments, run:

   ```bash
   php artisan aether-lms:enroll-groups
   ```

   It prints one line per course, such as `course-id: 12 written.`, then the total, and writes nothing a second time. Add `--course=<course id>` for one course.

## When someone leaves

Removing a member from the group, removing the group from the course, or deleting the group ends that member's access to the course, whether it is `free` or `closed`. Their enrollment, completed lessons and quiz attempts are kept, and adding them back opens the course again on the same enrollment.

A member who enrolled themselves in a `free` course before joining the group keeps that enrollment when they leave it. The enroll control shows a group member as already enrolled, so it offers no button to enroll after joining.

**Note:** the `groups` feature switch turns all of this off. The field is then ignored, and the command refuses to run.

## Reference

- [Configuration](Configuration.md): the `groups` and `enrollment` switches.
- [Commands, routes and events](Commands-routes-and-events.md): `aether-lms:enroll-groups` and the `LearnerEnrolled` event.
