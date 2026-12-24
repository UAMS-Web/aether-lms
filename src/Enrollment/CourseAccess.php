<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Enrollment;

use Statamic\Contracts\Auth\User;
use Statamic\Entries\Entry;
use UAMSWeb\Aether\Lms\Records\Enrollment;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;
use UAMSWeb\Aether\Lms\Structure\CourseOutline;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * Decides who may enroll in a course and who may view its lessons and topics,
 * from the course's access mode.
 *
 * - `open`: anyone may view the course's content, and nobody needs to enroll.
 * - `free`: a signed-in user enrolls themselves, and only an enrolled user views the content.
 * - `closed`: nobody enrolls themselves, and only an enrolled user views the content.
 *
 * Staff (a super user, or a user who may view course entries in the Control
 * Panel) view the content of every course without enrolling.
 */
final readonly class CourseAccess
{
    /**
     * The access mode a course takes when it names none, as the course blueprint's default does.
     */
    public const string DEFAULT_MODE = 'open';

    /**
     * The permission that makes a user staff for every course.
     */
    public const string STAFF_PERMISSION = 'view '.Structure::COURSES.' entries';

    /**
     * @param  CourseOutline  $outline  Resolves a lesson's or topic's course.
     * @param  LearnerRecords  $records  Reads a learner's enrollments.
     */
    public function __construct(
        private CourseOutline $outline,
        private LearnerRecords $records,
    ) {}

    /**
     * A course's access mode.
     *
     * @param  Entry  $course  A course entry.
     * @return string `open`, `free` or `closed`. A course naming no mode is `open`; one naming a mode the add-on does not know is `closed`.
     */
    public function mode(Entry $course): string
    {
        // Read the saved value, falling back to the blueprint's default when none is saved
        $mode = $course->get('access_mode');
        if ($mode === null || $mode === '') {
            return self::DEFAULT_MODE;
        }

        // Refuse what an unknown value might have meant to allow
        return is_string($mode) && in_array($mode, Structure::ACCESS_MODES, true) ? $mode : 'closed';
    }

    /**
     * The live course a lesson or topic belongs to.
     *
     * @param  Entry  $entry  A lesson or topic entry.
     * @return ?Entry The course, or null when the entry is neither, or its lesson or course is missing or not live.
     */
    public function courseFor(Entry $entry): ?Entry
    {
        // Resolve a topic through its lesson
        $lesson = match ($entry->collectionHandle()) {
            Structure::LESSONS => $entry,
            Structure::TOPICS => $this->outline->lessonOf($entry),
            default => null,
        };

        return $lesson instanceof Entry ? $this->outline->courseOf($lesson) : null;
    }

    /**
     * Whether a user is staff, who view every course's content without enrolling.
     *
     * @param  ?User  $user  The signed-in user, or null for a visitor.
     * @return bool True for a super user, or a user who may view course entries in the Control Panel.
     */
    public function isStaff(?User $user): bool
    {
        return $user instanceof User && ($user->isSuper() || $user->hasPermission(self::STAFF_PERMISSION));
    }

    /**
     * Whether a user is enrolled in a course.
     *
     * @param  ?User  $user  The signed-in user, or null for a visitor.
     * @param  Entry  $course  A course entry.
     * @return bool True when an enrollment is recorded.
     */
    public function isEnrolled(?User $user, Entry $course): bool
    {
        return $user instanceof User && $this->records->enrollment(self::userId($user), self::entryId($course)) instanceof Enrollment;
    }

    /**
     * A user's id, as the learner records store it.
     *
     * @param  User  $user  A user.
     * @return string The id.
     *
     * @throws \UnexpectedValueException When the user has no id, which would share one learner's records among every such user.
     */
    public static function userId(User $user): string
    {
        $id = $user->getAuthIdentifier();
        if ((is_string($id) && $id !== '') || is_int($id)) {
            return (string) $id;
        }

        throw new \UnexpectedValueException('A user with no id cannot enroll or be checked for enrollment.');
    }

    /**
     * An entry's id, as the learner records store it.
     *
     * @param  Entry  $entry  An entry.
     * @return string The id.
     */
    public static function entryId(Entry $entry): string
    {
        $id = $entry->id();

        return is_string($id) || is_int($id) ? (string) $id : '';
    }

    /**
     * An entry's site-relative address.
     *
     * @param  Entry  $entry  An entry.
     * @return ?string The address, or null when its collection gives it none.
     */
    public static function url(Entry $entry): ?string
    {
        $url = $entry->url();

        return is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * Whether a user may view a course's lessons and topics.
     *
     * @param  ?User  $user  The signed-in user, or null for a visitor.
     * @param  Entry  $course  A course entry.
     * @return bool True for an open course, for staff, and for an enrolled user.
     */
    public function canView(?User $user, Entry $course): bool
    {
        return $this->mode($course) === 'open' || $this->isStaff($user) || $this->isEnrolled($user, $course);
    }

    /**
     * Whether a user may enroll themselves in a course.
     *
     * @param  ?User  $user  The signed-in user, or null for a visitor.
     * @param  Entry  $course  A course entry.
     * @return bool True for a signed-in user and a free course.
     */
    public function canSelfEnroll(?User $user, Entry $course): bool
    {
        return $user instanceof User && $this->mode($course) === 'free';
    }
}
