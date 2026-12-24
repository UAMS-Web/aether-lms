<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Statamic\Contracts\Auth\User;
use Statamic\Contracts\Auth\UserGroup as UserGroupContract;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\UserGroup;
use Statamic\Query\Builder as QueryBuilder;
use Statamic\Query\EloquentQueryBuilder;
use UAMSWeb\Aether\Lms\Enrollment\CourseAccess;
use UAMSWeb\Aether\Lms\Features;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;
use UAMSWeb\Aether\Lms\Structure\CourseOutline;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * Records an enrollment for every current member of each course's user groups.
 *
 * A group member is enrolled without a row until they first open a lesson, so
 * this fills in the rows for members who have not, for reports and progress that
 * read them. A member already enrolled keeps the row they have, so the command
 * can be run again and writes only what is missing.
 */
#[Description("Record an enrollment for every member of each course's user groups")]
#[Signature('aether-lms:enroll-groups {--course= : The id of one course to fill in, instead of every course}')]
final class EnrollGroups extends Command
{
    /**
     * Fill in the enrollments and report how many were written.
     *
     * @param  LearnerRecords  $records  Writes the enrollments.
     * @param  CourseAccess  $access  Reads each course's access mode.
     * @return int The exit status: 0 on success, 1 when a feature it needs is off or the course is not found.
     */
    public function handle(LearnerRecords $records, CourseAccess $access): int
    {
        // Refuse when enrollment or groups are switched off
        foreach ([Features::ENROLLMENT, Features::GROUPS] as $feature) {
            if (! Features::enabled($feature)) {
                $this->error("The {$feature} feature is off (aether-lms.features.{$feature}), so no enrollment was written.");

                return self::FAILURE;
            }
        }

        // Take the one course asked for, or every live course
        $courses = $this->courses();
        if ($courses === null) {
            return self::FAILURE;
        }

        // Enroll each member of each course's groups, counting the rows written
        $total = 0;
        foreach ($courses as $course) {
            $id = CourseAccess::entryId($course);
            if ($access->mode($course) === 'open') {
                $this->line("Skipped {$id}: an open course enrolls nobody.");

                continue;
            }

            $written = 0;
            foreach (CourseAccess::groups($course) as $handle) {
                $group = UserGroup::find($handle);
                if (! $group instanceof UserGroupContract) {
                    $this->warn("Skipped group {$handle} on {$id}: no such group.");

                    continue;
                }

                // Read the members through either of Statamic's user stores
                $query = $group->queryUsers();
                $members = $query instanceof QueryBuilder || $query instanceof EloquentQueryBuilder ? $query->get() : null;
                if (! is_iterable($members)) {
                    $this->warn("Skipped group {$handle} on {$id}: its members cannot be read from this user store.");

                    continue;
                }

                foreach ($members as $user) {
                    if ($user instanceof User && $records->enrollThroughGroup(CourseAccess::userId($user), $id)) {
                        $written++;
                    }
                }
            }

            $this->line("{$id}: {$written} written.");
            $total += $written;
        }

        $this->info("Wrote {$total} ".Str::plural('enrollment', $total).'.');

        return self::SUCCESS;
    }

    /**
     * The courses to fill in.
     *
     * @return ?list<Entry> The live courses, as written and by id, or null after reporting that the course asked for is not one.
     */
    private function courses(): ?array
    {
        // Every live course, once each
        $option = $this->option('course');
        if (! is_string($option) || $option === '') {
            $courses = [];
            foreach (Entries::whereCollection(Structure::COURSES)->all() as $entry) {
                $live = $entry instanceof Entry ? CourseOutline::live(CourseAccess::origin($entry), Structure::COURSES) : null;
                if ($live instanceof Entry) {
                    $courses[CourseAccess::entryId($live)] = $live;
                }
            }

            // Report them by id, so two runs read alike
            ksort($courses, SORT_STRING);

            return array_values($courses);
        }

        // The course asked for, which must be live
        $found = Entries::find($option);
        $course = $found instanceof Entry ? CourseOutline::live(CourseAccess::origin($found), Structure::COURSES) : null;
        if (! $course instanceof Entry) {
            $this->error("No live course has the id {$option}.");

            return null;
        }

        return [$course];
    }
}
