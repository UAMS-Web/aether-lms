<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms;

/**
 * Reads the per-feature switches in `config/aether-lms.php`.
 *
 * A switch that is missing from the config counts as on, matching the file's
 * defaults, so a host that publishes an older copy of the config, or none at
 * all, keeps every feature.
 */
final class Features
{
    /**
     * Course, lesson and topic collections and their blueprints.
     */
    public const string STRUCTURE = 'structure';

    /**
     * Quiz entries and quiz attempts.
     */
    public const string QUIZZES = 'quizzes';

    /**
     * Enrolling a signed-in user in a course.
     */
    public const string ENROLLMENT = 'enrollment';

    /**
     * Lesson completion and gated progression.
     */
    public const string PROGRESS = 'progress';

    /**
     * Issuing a certificate on course completion.
     */
    public const string CERTIFICATES = 'certificates';

    /**
     * The learner dashboard.
     */
    public const string DASHBOARD = 'dashboard';

    /**
     * Enrolling a cohort through a user group.
     */
    public const string GROUPS = 'groups';

    /**
     * Staff reporting: the Control Panel's course report, its export, and the review of quiz attempts pending a mark.
     */
    public const string REPORTING = 'reporting';

    /**
     * Page builder blocks.
     */
    public const string BLOCKS = 'blocks';

    /**
     * Every feature switch, in the order the config lists them.
     */
    public const array ALL = [
        self::STRUCTURE,
        self::QUIZZES,
        self::ENROLLMENT,
        self::PROGRESS,
        self::CERTIFICATES,
        self::DASHBOARD,
        self::GROUPS,
        self::REPORTING,
        self::BLOCKS,
    ];

    /**
     * Whether a feature is switched on.
     *
     * @param  self::STRUCTURE|self::QUIZZES|self::ENROLLMENT|self::PROGRESS|self::CERTIFICATES|self::DASHBOARD|self::GROUPS|self::REPORTING|self::BLOCKS  $feature  One of this class's feature constants.
     * @return bool True unless the config switches the feature off.
     */
    public static function enabled(string $feature): bool
    {
        return (bool) config("aether-lms.features.{$feature}", true);
    }
}
