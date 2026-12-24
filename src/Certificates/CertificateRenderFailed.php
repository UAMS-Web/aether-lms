<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Certificates;

/**
 * A certificate's PDF could not be made, such as when Node, Puppeteer or the browser is missing.
 */
final class CertificateRenderFailed extends \RuntimeException {}
