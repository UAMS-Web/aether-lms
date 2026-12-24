<?php

declare(strict_types=1);

// cspell:ignore Crockford ABCDEFGHJKMNPQRSTVWXYZ

namespace UAMSWeb\Aether\Lms\Certificates;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Statamic\Auth\User;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\User as Users;
use UAMSWeb\Aether\Lms\Enrollment\CourseAccess;
use UAMSWeb\Aether\Lms\Events\CertificateIssued;
use UAMSWeb\Aether\Lms\Records\Enrollment;
use UAMSWeb\Aether\Lms\Records\IssuedCertificate;

/**
 * Issues a learner's certificate for a completed course, once.
 *
 * The only code that creates rows of `lms_certificate_issued`; {@see CertificateDocument}
 * only records where a rendered PDF is stored. The row is written with an insert
 * that the table's unique learner and course pair turns into a no-op when the
 * certificate already exists, so a completion announced twice, or two requests
 * at once, leave one certificate and fire one {@see CertificateIssued}.
 */
final class CertificateIssuer
{
    /**
     * The characters a verification code is made of: Crockford's base 32, which
     * leaves out I, L, O and U so a code read aloud or copied by hand is not misread.
     */
    public const string ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    /**
     * How many characters a verification code has: 60 random bits.
     */
    public const int CODE_LENGTH = 12;

    /**
     * How many codes are tried before giving up, should a new code collide with an issued one.
     */
    private const int ATTEMPTS = 3;

    /**
     * Issue the certificate a completed enrollment earns, unless its course has no template or it was already issued.
     *
     * @param  Enrollment  $enrollment  A completed enrollment.
     * @return ?IssuedCertificate The certificate, or null when the course issues none or the learner cannot be found.
     */
    public function issue(Enrollment $enrollment): ?IssuedCertificate
    {
        // Issue nothing when certificates are off, the enrollment is not complete, or the course has no template
        $completedAt = $enrollment->completed_at;
        if (! Certificates::enabled() || $completedAt === null) {
            return null;
        }

        $template = Certificates::templateFor($enrollment->course_id);
        $course = Entries::find($enrollment->course_id);
        if (! $template instanceof Entry || ! $course instanceof Entry) {
            return null;
        }

        // Return a certificate already issued without reading the learner again
        $existing = $this->for($enrollment->user_id, $enrollment->course_id);
        if ($existing instanceof IssuedCertificate) {
            return $existing;
        }

        // Refuse a learner who no longer exists, saying which, since a certificate needs their name
        $user = Users::find($enrollment->user_id);
        if (! $user instanceof User) {
            Log::warning('Aether LMS issued no certificate: the learner could not be found.', ['user_id' => $enrollment->user_id, 'course_id' => $enrollment->course_id]);

            return null;
        }

        // Write the row, retrying with a new code should the code, and not the learner, already be taken
        for ($attempt = 0; $attempt < self::ATTEMPTS; $attempt++) {
            $written = IssuedCertificate::query()->insertOrIgnore([
                'user_id' => $enrollment->user_id,
                'course_id' => $enrollment->course_id,
                'template_id' => CourseAccess::entryId($template),
                'code' => self::code(),
                'learner_name' => self::learnerName($user),
                'course_title' => self::title($course),
                'completed_at' => $completedAt,
                'issued_at' => Date::now(),
                'lang' => CertificateDocument::langFor($course),
                'timezone' => Certificates::timezone(),
            ]);

            $certificate = $this->for($enrollment->user_id, $enrollment->course_id);
            if ($certificate instanceof IssuedCertificate) {
                if ($written === 1) {
                    event(new CertificateIssued($certificate));
                }

                return $certificate;
            }
        }

        throw new \RuntimeException("Aether LMS could not issue a certificate to user {$enrollment->user_id} for course {$enrollment->course_id}: every verification code tried was taken.");
    }

    /**
     * Issue the certificate as {@see self::issue()} does, logging a failure instead of throwing it.
     *
     * Completing a course and showing a learner their certificate call this, so a
     * certificate that cannot be issued never fails the request around it. The
     * completion is already saved by then, so the tag tries again on the learner's
     * next visit.
     *
     * @param  Enrollment  $enrollment  A completed enrollment.
     * @return ?IssuedCertificate The certificate, or null when none was issued.
     */
    public function issueOrLog(Enrollment $enrollment): ?IssuedCertificate
    {
        // Catch everything: a database error, every code taken, or a site's own listener on CertificateIssued.
        // Issue inside a transaction, a savepoint when one is open, so a failed query is rolled back alone
        // and does not leave PostgreSQL refusing the rest of the request's transaction.
        try {
            return DB::transaction(fn (): ?IssuedCertificate => $this->issue($enrollment));
        } catch (\Throwable $throwable) {
            Log::error('Aether LMS could not issue a certificate.', ['user_id' => $enrollment->user_id, 'course_id' => $enrollment->course_id, 'error' => $throwable->getMessage()]);

            return null;
        }
    }

    /**
     * A learner's certificate for a course.
     *
     * @param  string  $userId  The Statamic user id.
     * @param  string  $courseId  The origin course entry id.
     * @return ?IssuedCertificate The certificate, or null when none was issued.
     */
    public function for(string $userId, string $courseId): ?IssuedCertificate
    {
        return IssuedCertificate::query()->where('user_id', $userId)->where('course_id', $courseId)->first();
    }

    /**
     * The certificate a verification code belongs to.
     *
     * @param  string  $code  The code, in any case and with any dashes or spaces a reader typed.
     * @return ?IssuedCertificate The certificate, or null when no certificate has the code.
     */
    public function byCode(string $code): ?IssuedCertificate
    {
        $code = self::normalize($code);
        if (strlen($code) !== self::CODE_LENGTH) {
            return null;
        }

        return IssuedCertificate::query()->where('code', $code)->first();
    }

    /**
     * A code as it is stored: upper case, without the dashes and spaces a reader may type.
     *
     * @param  string  $code  The code as typed.
     * @return string The code as stored.
     */
    public static function normalize(string $code): string
    {
        return strtoupper((string) preg_replace('/[\s-]+/', '', $code));
    }

    /**
     * A new random verification code.
     *
     * @return string The code.
     */
    public static function code(): string
    {
        $code = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }

    /**
     * The name a certificate is issued in: the user's name, or their email address when they have none.
     *
     * @param  User  $user  The learner.
     * @return string The name.
     */
    public static function learnerName(User $user): string
    {
        $name = $user->name();
        $email = $user->email();

        return is_string($name) && trim($name) !== '' ? trim($name) : (is_string($email) ? $email : '');
    }

    /**
     * A course's title.
     *
     * @param  Entry  $course  The course.
     * @return string The title.
     */
    private static function title(Entry $course): string
    {
        $title = $course->value('title');

        return is_string($title) ? trim($title) : '';
    }
}
