<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Tests\Support;

use UAMSWeb\Aether\Lms\Certificates\CertificateRenderer;
use UAMSWeb\Aether\Lms\Certificates\CertificateRenderFailed;

/**
 * A renderer that records the HTML it is given and returns fixed bytes, or fails when told to.
 */
final class FakeCertificateRenderer implements CertificateRenderer
{
    /**
     * The bytes every render returns.
     */
    public const string PDF = "%PDF-1.4\nfake certificate\n";

    /**
     * The HTML of each render, in order.
     *
     * @var list<string>
     */
    public array $rendered = [];

    /**
     * @param  bool  $fail  Whether every render fails.
     */
    public function __construct(public bool $fail = false) {}

    /**
     * Record the HTML, then return the fixed bytes or fail.
     *
     * @param  string  $html  The certificate as HTML.
     * @return string The fixed bytes.
     *
     * @throws CertificateRenderFailed When the renderer was told to fail.
     */
    #[\Override]
    public function render(string $html): string
    {
        $this->rendered[] = $html;
        if ($this->fail) {
            throw new CertificateRenderFailed('The fake renderer was told to fail.');
        }

        return self::PDF;
    }
}
