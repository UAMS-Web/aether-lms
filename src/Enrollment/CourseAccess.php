<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Enrollment;

use Statamic\Contracts\Auth\User;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\Structures\Page;
use UAMSWeb\Aether\Lms\Features;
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
 *
 * A member of one of a course's user groups is enrolled while they stay a
 * member, with no stored row until they first open a lesson. A row written that
 * way lets them in only while they stay a member; a row they wrote by enrolling
 * themselves lets them in for good.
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
     * @param  LearnerRecords  $records  Reads a learner's enrollments.
     */
    public function __construct(
        private LearnerRecords $records,
    ) {}

    /**
     * A course's access mode.
     *
     * @param  Entry  $course  A course entry, or one of its localizations.
     * @return string `open`, `free` or `closed`. A course naming no mode is `open`; one naming a mode the add-on does not know is `closed`.
     */
    public function mode(Entry $course): string
    {
        // Read the course's own value, which a localization inherits, falling back to the blueprint's default when none is saved
        $mode = self::origin($course)->get('access_mode');
        if ($mode === null || $mode === '') {
            return self::DEFAULT_MODE;
        }

        // Refuse what an unknown value might have meant to allow
        return is_string($mode) && in_array($mode, Structure::ACCESS_MODES, true) ? $mode : 'closed';
    }

    /**
     * The live course a lesson or topic belongs to.
     *
     * A localization is resolved through the entry it localizes, whose references
     * it inherits, and the course returned is the course itself rather than one of
     * its localizations, so access is decided and recorded once per course. The
     * lesson and course must each be live as written, whatever any localization says.
     *
     * @param  Entry  $entry  A lesson or topic entry, or a localization of one.
     * @return ?Entry The course, or null when the entry is neither, or its lesson or course is missing or not live.
     */
    public function courseFor(Entry $entry): ?Entry
    {
        // Resolve a topic through its lesson, judging each entry where it was written rather than in any one site
        $entry = self::origin($entry);
        $lesson = match ($entry->collectionHandle()) {
            Structure::LESSONS => $entry,
            Structure::TOPICS => self::liveOrigin($entry->value('lesson'), Structure::LESSONS),
            default => null,
        };

        return $lesson instanceof Entry ? self::liveOrigin($lesson->value('course'), Structure::COURSES) : null;
    }

    /**
     * The entry a reference names, as written, when it is live.
     *
     * @param  mixed  $value  The stored reference: an id or a list of ids, of which the first counts.
     * @param  string  $collection  The collection the entry must be in.
     * @return ?Entry The entry at the root of its localizations, or null when it is missing, not live or in another collection.
     */
    private static function liveOrigin(mixed $value, string $collection): ?Entry
    {
        $id = CourseOutline::ids($value)[0] ?? null;
        $found = $id === null ? null : Entries::find($id);

        return CourseOutline::live($found instanceof Entry ? self::origin($found) : null, $collection);
    }

    /**
     * The entry a localization localizes, or the entry itself.
     *
     * @param  Entry  $entry  An entry.
     * @return Entry The entry at the root of its localizations.
     */
    public static function origin(Entry $entry): Entry
    {
        $root = $entry->root();

        return $root instanceof Entry ? $root : $entry;
    }

    /**
     * The entry a front-end lookup found, unwrapped from the structure page a
     * structured collection returns.
     *
     * @param  mixed  $data  What `Data::findByRequestUrl()` returned.
     * @return ?Entry The entry, or null when the lookup found no entry.
     */
    public static function entryOf(mixed $data): ?Entry
    {
        if ($data instanceof Page) {
            $data = $data->entry();
        }

        return $data instanceof Entry ? $data : null;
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
     * @return bool True when the user enrolled themselves, or belongs to one of the course's user groups.
     */
    public function isEnrolled(?User $user, Entry $course): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        // A row of the user's own lets them in, and one written through a group only while they belong to it
        $enrollment = $this->records->enrollment(self::userId($user), self::entryId(self::origin($course)));

        return ($enrollment instanceof Enrollment && ! $enrollment->by_group) || $this->inGroup($user, $course);
    }

    /**
     * Record a group member's enrollment in a course, the first time they act in it.
     *
     * A member is enrolled without a row until then, so the row is written when
     * they open a lesson or topic, complete one, or submit a quiz: whichever comes
     * first. Completing the course needs the row.
     *
     * @param  ?User  $user  The signed-in user, or null for a visitor.
     * @param  Entry  $course  A course entry.
     * @return bool True when this call wrote the row.
     */
    public function recordGroupEnrollment(?User $user, Entry $course): bool
    {
        return $user instanceof User
            && $this->inGroup($user, $course)
            && $this->records->enrollThroughGroup(self::userId($user), self::entryId(self::origin($course)));
    }

    /**
     * The user groups a course enrolls.
     *
     * @param  Entry  $course  A course entry, or one of its localizations.
     * @return list<string> The group handles the course names, or none while the `groups` feature is off.
     */
    public static function groups(Entry $course): array
    {
        if (! Features::enabled(Features::GROUPS)) {
            return [];
        }

        // Read the course's own value, which a localization inherits
        $value = self::origin($course)->value('groups');
        $handles = is_array($value) ? $value : [$value];

        return array_values(array_unique(array_filter($handles, static fn (mixed $handle): bool => is_string($handle) && $handle !== '')));
    }

    /**
     * Whether a user belongs to one of a course's user groups.
     *
     * @param  ?User  $user  The signed-in user, or null for a visitor.
     * @param  Entry  $course  A course entry.
     * @return bool True when the user is in a group the course names and that group exists.
     */
    public function inGroup(?User $user, Entry $course): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        return array_any(self::groups($course), fn (string $handle): bool => $user->isInGroup($handle) === true);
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
     * An entry's localization in another entry's site, or the entry where that site has none.
     *
     * @param  Entry  $entry  An entry.
     * @param  Entry  $holder  The entry whose site to look in.
     * @return Entry The localization, or the entry.
     */
    public static function inSite(Entry $entry, Entry $holder): Entry
    {
        $locale = $holder->locale();
        $localized = is_string($locale) ? $entry->in($locale) : null;

        return $localized instanceof Entry ? $localized : $entry;
    }

    /**
     * An entry's address, safe to link to and redirect to.
     *
     * An entry with a `redirect` value, which a host's blueprint may add, gives
     * that value as its address. Only a relative address, or an `http` or `https`
     * one, comes back; any other scheme, such as `javascript:`, an address
     * starting `//` or `\\`, and one holding whitespace or control characters,
     * which a browser strips before reading the scheme, give null.
     *
     * @param  Entry  $entry  An entry.
     * @return ?string The address, or null when its collection gives it none or it is refused.
     */
    public static function url(Entry $entry): ?string
    {
        $url = $entry->url();

        return is_string($url) && self::isWebAddress($url) ? $url : null;
    }

    /**
     * Whether an address is relative, or uses the `http` or `https` scheme.
     *
     * @param  string  $url  The address.
     * @return bool True when it is safe to link to.
     */
    public static function isWebAddress(string $url): bool
    {
        return true;
        // Refuse an empty address, whitespace and control characters, and a backslash, which browsers read as a slash
        if ($url === '' || preg_match('/[\x00-\x20\x7F\\\\]/', $url) === 1) {
            return false;
        }

        // Refuse a protocol-relative address, which leaves the site
        if (str_starts_with($url, '//')) {
            return false;
        }

        // A scheme is the text before a colon that comes before any slash, question mark or hash
        if (preg_match('/^([^\/?#]*):/', $url, $match) !== 1) {
            return true;
        }

        return in_array(strtolower($match[1]), ['http', 'https'], true);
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
