<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Certificates;

use Illuminate\Http\Response;
use UAMSWeb\Aether\Lms\Records\IssuedCertificate;

/**
 * The public page that says whether a verification code is valid: `GET /!/aether-lms/certificates/{code}`.
 *
 * A valid code shows only that, the course and the completion date, never the
 * learner's name, email address or anything else about them. An unknown code,
 * or any code while certificates are off, answers 404 with a page saying so.
 */
final readonly class VerifyController
{
    /**
     * The route's name.
     */
    public const string ROUTE = 'statamic.aether-lms.certificate.verify';

    /**
     * The rate limiter both certificate routes use.
     */
    public const string RATE_LIMITER = 'aether-lms.certificates';

    /**
     * @param  CertificateIssuer  $issuer  Finds the certificate by its code.
     */
    public function __construct(private CertificateIssuer $issuer) {}

    /**
     * Show whether the code is valid.
     *
     * @param  string  $code  The code a reader typed or followed.
     * @return Response The page, 200 for a valid code and 404 otherwise.
     */
    public function __invoke(string $code): Response
    {
        $certificate = Certificates::enabled() ? $this->issuer->byCode($code) : null;
        $data = $certificate instanceof IssuedCertificate
            ? [
                'valid' => true,
                'code' => $certificate->code,
                'course_title' => $certificate->course_title,
                'completed_on' => CertificateDocument::date($certificate, CertificateDocument::lang($certificate)),
                'completed_lang' => CertificateDocument::lang($certificate),
            ]
            : ['valid' => false, 'code' => substr(CertificateIssuer::normalize($code), 0, 32)];

        return response()->view('aether-lms::verify', $data, $certificate instanceof IssuedCertificate ? 200 : 404)
            ->header('X-Robots-Tag', 'noindex');
    }
}
