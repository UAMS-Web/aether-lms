<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Enrollment;

use Statamic\Contracts\Auth\User;
use Statamic\Entries\Entry;

/**
 * What the enroll tag and the explanation page show for a course and a user.
 */
final readonly class EnrollmentState
{
    /**
     * The route that enrolls the signed-in user.
     */
    public const string ROUTE = 'statamic.aether-lms.enroll';

    /**
     * @param  CourseAccess  $access  Decides the user's access to the course.
     */
    public function __construct(private CourseAccess $access) {}

    /**
     * The view data for a course and a user.
     *
     * @param  Entry  $course  A course entry.
     * @param  ?User  $user  The signed-in user, or null for a visitor.
     * @return array{course_id: string, course_title: string, course_url: ?string, access_mode: string, signed_in: bool, enrolled: bool, can_enroll: bool, enroll_url: string, login_url: string} The values a view reads.
     */
    public function for(Entry $course, ?User $user): array
    {
        $id = CourseAccess::entryId(CourseAccess::origin($course));
        $url = CourseAccess::url($course);

        return [
            'course_id' => $id,
            'course_title' => is_string($title = $course->get('title')) ? $title : $id,
            'course_url' => $url,
            'access_mode' => $this->access->mode($course),
            'signed_in' => $user instanceof User,
            'enrolled' => $this->access->isEnrolled($user, $course),
            'can_enroll' => $this->access->canSelfEnroll($user, $course),
            'enroll_url' => route(self::ROUTE, ['course' => $id]),
            'login_url' => self::loginUrl($url),
        ];
    }

    /**
     * The sign-in address, asking the site to come back to a course afterward.
     *
     * @param  ?string  $back  The course's path, or null when it has none.
     * @return string The configured sign-in address, with `redirect` added when there is a path.
     */
    public static function loginUrl(?string $back): string
    {
        $login = config('aether-lms.enrollment.login_url');
        $login = is_string($login) && $login !== '' ? $login : '/login';

        // Only a site-relative path is passed back, so the parameter cannot send a visitor elsewhere
        if ($back === null || ! str_starts_with($back, '/') || str_starts_with($back, '//')) {
            return $login;
        }

        return $login.(str_contains($login, '?') ? '&' : '?').'redirect='.rawurlencode($back);
    }
}
