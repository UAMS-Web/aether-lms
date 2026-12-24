<?php

declare(strict_types=1);

use UAMSWeb\Aether\Lms\Certificates\BrowsershotRenderer;
use UAMSWeb\Aether\Lms\Certificates\CertificateRenderFailed;

/**
 * The Browsershot renderer turns every refusal into a {@see CertificateRenderFailed},
 * which the download answers with its 503 page. These refusals happen before a
 * browser starts, so no browser is needed here; the real render is
 * `tests/Render/RenderedCertificateTest.php`.
 *
 * @command  vendor/bin/pest tests/Integration/Certificates/BrowsershotRendererTest.php
 */
it('turns HTML Browsershot refuses into a failed render, rather than an error', function (string $html): void {
    // Render HTML that names `view-source` or a local address, as a course title might
    $render = fn (): string => (new BrowsershotRenderer)->render($html);

    // Expect a failed render, wrapping Browsershot's refusal
    expect($render)->toThrow(CertificateRenderFailed::class, 'Browsershot could not render the certificate');
})->with([
    'view-source' => ['<html><title>Debugging pages with View-Source</title></html>'],
    'a local address' => ['<html><body><p>Served from //127.0.0.1/</p></body></html>'],
]);
