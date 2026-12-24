<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Certificates;

use UAMSWeb\Aether\Lms\Events\CourseCompleted;

/**
 * Issues the certificate a course's completion earns, when the course has a template.
 *
 * A certificate that cannot be issued is logged rather than thrown, so it never
 * fails the request that completed the course.
 */
final readonly class IssueCertificate
{
    /**
     * @param  CertificateIssuer  $issuer  Writes the certificate once.
     */
    public function __construct(private CertificateIssuer $issuer) {}

    /**
     * Issue the certificate for the completed enrollment.
     *
     * @param  CourseCompleted  $event  The completion.
     */
    public function handle(CourseCompleted $event): void
    {
        $this->issuer->issueOrLog($event->enrollment);
    }
}
