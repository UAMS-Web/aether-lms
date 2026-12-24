<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Tags;

use Statamic\Entries\Entry;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\User;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Lms\Certificates\CertificateDocument;
use UAMSWeb\Aether\Lms\Certificates\CertificateIssuer;
use UAMSWeb\Aether\Lms\Certificates\Certificates;
use UAMSWeb\Aether\Lms\Certificates\DownloadController;
use UAMSWeb\Aether\Lms\Certificates\VerifyController;
use UAMSWeb\Aether\Lms\Enrollment\CourseAccess;
use UAMSWeb\Aether\Lms\Enrollment\EnrollmentGuard;
use UAMSWeb\Aether\Lms\Progress\Progress;
use UAMSWeb\Aether\Lms\Records\Enrollment;
use UAMSWeb\Aether\Lms\Records\IssuedCertificate;
use UAMSWeb\Aether\Lms\Structure\CourseOutline;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * `{{ lms_certificate }}`: the signed-in user's certificate for a course.
 *
 * It takes the course from its `course` parameter, or from the page it is on: a
 * course, or a lesson or topic of one. Alone it renders the download address, or
 * nothing when the user has no certificate for the course; as a pair it gives
 * `issued`, `code`, `completed_on`, `download_url` and `verify_url`. It renders
 * nothing unless certificates are on and the course is live. A learner who
 * completed the course and has no certificate, because issuing it failed or the
 * template came later, is issued one here. A page that renders it is sent
 * uncacheable, since what it shows depends on who asks.
 */
final class LmsCertificate extends Tags
{
    /**
     * The tag's handle.
     *
     * @var string
     */
    protected static $handle = 'lms_certificate';

    /**
     * Render the user's certificate for the course.
     *
     * @return string The download address, the pair's markup, or an empty string.
     */
    public function index(): string
    {
        // Find the course the tag names, or the page's course
        $id = $this->params->get('course') ?? $this->context->get('id');
        $found = is_scalar($id) || $id instanceof \Stringable ? Entries::find((string) $id) : null;
        $course = Certificates::enabled() ? (CourseOutline::live($found, Structure::COURSES) ?? app(Progress::class)->step($found)['course'] ?? null) : null;
        if (! $course instanceof Entry) {
            return '';
        }

        // Keep the page out of every cache: what it shows depends on who asks
        request()->attributes->set(EnrollmentGuard::PER_USER, true);

        // Read the user's certificate for the origin course, issuing it now when the course is complete and none was issued
        $user = User::current();
        $certificate = $user === null ? null : $this->certificate(CourseAccess::userId($user), CourseAccess::entryId(CourseAccess::origin($course)));
        $values = $certificate instanceof IssuedCertificate
            ? [
                'issued' => true,
                'code' => $certificate->code,
                'completed_on' => CertificateDocument::date($certificate, CertificateDocument::lang($certificate)),
                'download_url' => route(DownloadController::ROUTE, ['code' => $certificate->code]),
                'verify_url' => route(VerifyController::ROUTE, ['code' => $certificate->code]),
            ]
            : ['issued' => false, 'code' => null, 'completed_on' => null, 'download_url' => null, 'verify_url' => null];

        if ($this->isPair) {
            return "{$this->parse($values)}";
        }

        return $values['download_url'] ?? '';
    }

    /**
     * The learner's certificate for a course, issued now when they completed it and have none.
     *
     * This issues a certificate that failed when the course was completed, or one
     * for a course whose template was published after the learner completed it.
     *
     * @param  string  $userId  The Statamic user id.
     * @param  string  $courseId  The origin course entry id.
     * @return ?IssuedCertificate The certificate, or null when there is none to give.
     */
    private function certificate(string $userId, string $courseId): ?IssuedCertificate
    {
        $issuer = app(CertificateIssuer::class);
        $certificate = $issuer->for($userId, $courseId);
        if ($certificate instanceof IssuedCertificate) {
            return $certificate;
        }

        $enrollment = Enrollment::query()->where('user_id', $userId)->where('course_id', $courseId)->whereNotNull('completed_at')->first();

        return $enrollment instanceof Enrollment ? $issuer->issueOrLog($enrollment) : null;
    }
}
