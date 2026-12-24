<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Records;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use UAMSWeb\Aether\Lms\Certificates\CertificateIssuer;

/**
 * A certificate issued to a learner for a course: a row of `lms_certificate_issued`.
 *
 * Created only by {@see CertificateIssuer}; {@see CertificateDocument} records where
 * the rendered PDF is stored.
 *
 * @property int $id The row id.
 * @property string $user_id The Statamic user id.
 * @property string $course_id The origin course entry id.
 * @property string $template_id The certificate template entry id.
 * @property string $code The verification code.
 * @property string $learner_name The learner's name when the certificate was issued.
 * @property string $course_title The course title when the certificate was issued.
 * @property CarbonImmutable $completed_at When the learner completed the course.
 * @property CarbonImmutable $issued_at When the certificate was issued.
 * @property ?string $lang The language the date is printed in, kept from issue; null for a certificate issued before it was kept.
 * @property ?string $timezone The timezone the date is printed in, kept from issue; null for a certificate issued before it was kept.
 * @property ?string $path Where the rendered PDF is stored on the certificates disk, or null before its first download.
 */
#[Table(name: 'lms_certificate_issued')]
#[WithoutTimestamps]
final class IssuedCertificate extends Model
{
    /**
     * The attribute casts.
     *
     * @return array<string, string>
     */
    #[\Override]
    protected function casts(): array
    {
        return [
            'completed_at' => 'immutable_datetime',
            'issued_at' => 'immutable_datetime',
        ];
    }
}
