<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Certificates;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Statamic\Facades\User;
use Symfony\Component\HttpFoundation\Response;
use UAMSWeb\Aether\Lms\Enrollment\CourseAccess;
use UAMSWeb\Aether\Lms\Records\IssuedCertificate;

/**
 * Sends an issued certificate's PDF to its learner or to staff: `GET /!/aether-lms/certificates/{code}/download`.
 *
 * Anyone else, a visitor included, is refused. The PDF is rendered on the first
 * download and stored; when it cannot be rendered the request answers 503 and
 * the failure is logged with the certificate's code.
 */
final readonly class DownloadController
{
    /**
     * The route's name.
     */
    public const string ROUTE = 'statamic.aether-lms.certificate.download';

    /**
     * @param  CertificateIssuer  $issuer  Finds the certificate by its code.
     * @param  CertificateDocument  $document  Renders and stores its PDF.
     * @param  CourseAccess  $access  Says who is staff.
     */
    public function __construct(
        private CertificateIssuer $issuer,
        private CertificateDocument $document,
        private CourseAccess $access,
    ) {}

    /**
     * Send the certificate, or refuse.
     *
     * @param  string  $code  The certificate's verification code.
     * @return Response The PDF as a download.
     */
    public function __invoke(string $code): Response
    {
        // Find nothing when certificates are off or no certificate has the code
        $certificate = Certificates::enabled() ? $this->issuer->byCode($code) : null;
        abort_if(! $certificate instanceof IssuedCertificate, 404);

        // Refuse anyone but the certificate's learner and staff
        $user = User::current();
        $owner = $user !== null && CourseAccess::userId($user) === $certificate->user_id;
        abort_unless($owner || $this->access->isStaff($user), 403);

        // Render the PDF the first time, saying which certificate failed when it cannot be
        try {
            $path = $this->document->pdf($certificate);
        } catch (CertificateRenderFailed $certificateRenderFailed) {
            Log::error('Aether LMS could not render a certificate.', ['code' => $certificate->code, 'error' => $certificateRenderFailed->getMessage()]);

            return response()->view('aether-lms::certificate-unavailable', ['course_title' => $certificate->course_title], 503)
                ->header('Retry-After', '60')
                ->header('Cache-Control', 'private, no-store');
        }

        $name = Str::limit(Str::slug($certificate->course_title), 80, '').'-certificate.pdf';

        return CertificateDocument::disk()->download($path, ltrim($name, '-'), [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
