<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Certificates;

use Spatie\Browsershot\Browsershot;
use Spatie\Browsershot\Exceptions\CouldNotTakeBrowsershot;
use Spatie\Browsershot\Exceptions\HtmlIsNotAllowedToContainFile;
use Spatie\Browsershot\Exceptions\RemoteConnectionException;
use Spatie\Browsershot\Exceptions\UnsuccessfulResponse;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;

/**
 * Renders a certificate to PDF in a headless Chromium through Browsershot.
 *
 * Needs Node, the `puppeteer` npm package and a browser on the server; the
 * `aether-lms.certificates.browsershot` settings say where each is when it is
 * not found on its own. Chromium's PDF is tagged, carries the document's
 * language and shows its title, which the accessibility bar asks for.
 */
final class BrowsershotRenderer implements CertificateRenderer
{
    /**
     * Render a certificate on US Letter, landscape, with its backgrounds and no margins.
     *
     * @param  string  $html  The certificate as a complete HTML document.
     * @return string The PDF's bytes.
     *
     * @throws CertificateRenderFailed When Browsershot could not make the PDF.
     */
    #[\Override]
    public function render(string $html): string
    {
        // Build the request inside the guard: Browsershot refuses HTML naming `view-source` or a local address before it starts a browser
        try {
            return $this->configure(Browsershot::html($html))
                ->disableJavascript()
                ->taggedPdf()
                ->format('Letter')
                ->landscape()
                ->showBackground()
                ->margins(0, 0, 0, 0)
                ->pdf();
        } catch (CouldNotTakeBrowsershot|HtmlIsNotAllowedToContainFile|RemoteConnectionException|UnsuccessfulResponse|ProcessFailedException|ProcessTimedOutException $exception) {
            throw new CertificateRenderFailed('Browsershot could not render the certificate: '.$exception->getMessage(), 0, $exception);
        }
    }

    /**
     * Apply the site's Browsershot settings: where Node, npm, the `node_modules` holding Puppeteer and the browser are, and the timeout.
     *
     * @param  Browsershot  $browsershot  The Browsershot about to render.
     * @return Browsershot The same Browsershot, configured.
     */
    public function configure(Browsershot $browsershot): Browsershot
    {
        $settings = [
            'node_binary' => $browsershot->setNodeBinary(...),
            'npm_binary' => $browsershot->setNpmBinary(...),
            'node_modules_path' => $browsershot->setNodeModulePath(...),
            'chrome_path' => $browsershot->setChromePath(...),
        ];
        foreach ($settings as $key => $apply) {
            $value = config("aether-lms.certificates.browsershot.{$key}");
            if (is_string($value) && $value !== '') {
                $apply($value);
            }
        }

        $browsershot->timeout(Certificates::renderTimeout());

        if (config('aether-lms.certificates.browsershot.no_sandbox') === true) {
            $browsershot->noSandbox();
        }

        return $browsershot;
    }
}
