<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Structure;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Refuses a course's `lessons` list when it names one lesson more than once.
 *
 * Navigation finds a lesson by its place in the list, and a second place
 * cannot say which one a learner is at; the course blueprint runs this rule on
 * the field so such a list is never saved from the Control Panel.
 */
final class DistinctLessons implements ValidationRule
{
    /**
     * Fail when any lesson id repeats.
     *
     * @param  string  $attribute  The field being validated.
     * @param  mixed  $value  The stored field value: an id or a list of ids.
     * @param  Closure(string, ?string=): mixed  $fail  Reports the failure.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $ids = CourseOutline::ids($value);
        if (count($ids) !== count(array_unique($ids))) {
            $fail('A course can list each lesson only once.');
        }
    }
}
