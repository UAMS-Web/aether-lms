<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Events;

use UAMSWeb\Aether\Lms\Records\IssuedCertificate;

/**
 * A learner was issued a certificate for a course.
 *
 * Fired by `CertificateIssuer` once, when the row is written; announcing the
 * course's completion again fires nothing.
 */
final readonly class CertificateIssued
{
    /**
     * @param  IssuedCertificate  $certificate  The row just written.
     */
    public function __construct(public IssuedCertificate $certificate) {}
}
