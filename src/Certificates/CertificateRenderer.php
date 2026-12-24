<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Certificates;

/**
 * Turns a certificate's HTML into a PDF.
 *
 * The add-on binds {@see BrowsershotRenderer}; a site or a test binds its own.
 */
interface CertificateRenderer
{
    /**
     * Render a certificate.
     *
     * @param  string  $html  The certificate as a complete HTML document.
     * @return string The PDF's bytes.
     *
     * @throws CertificateRenderFailed When the PDF could not be made.
     */
    public function render(string $html): string;
}
