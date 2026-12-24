<?php

declare(strict_types=1);

// cspell:ignore Castellanos Fernández María Torre Ödeg FEFF

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use UAMSWeb\Aether\Lms\Certificates\BrowsershotRenderer;
use UAMSWeb\Aether\Lms\Certificates\CertificateDocument;
use UAMSWeb\Aether\Lms\Certificates\CertificateRenderer;
use UAMSWeb\Aether\Lms\Records\IssuedCertificate;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;

/**
 * A certificate rendered by a real headless Chromium through Browsershot is a
 * tagged PDF with its language set and its title shown: the accessibility bar
 * chosen on UAMS-Web/aether-lms#11.
 *
 * Outside the Unit and Integration suites, because it needs Node, the
 * `puppeteer` npm package and a browser. The `Certificate PDF (real render)` CI
 * job installs them and runs this file; locally, run `npm ci`, then
 * `npx puppeteer browsers install chrome-headless-shell`, then the command below. With no
 * browser it fails rather than skips, so a broken install cannot pass.
 *
 * @command  vendor/bin/pest tests/Render
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Give the test its content, a course with a long title and a template, and a learner with a long non-ASCII name who completed it
    $this->directory = certificateContent();
    app()->instance(CertificateRenderer::class, new BrowsershotRenderer);
    enrollmentCourse('course', 'free');
    certificateRetitle('course', 'Interprofessional Communication and Patient Safety in High-Acuity Clinical Environments: Advanced Practice Certification for Nurses, Physicians, and Allied Health Professionals');
    certificateTemplate('template', 'course');
    certificateLearner('learner', 'María Guadalupe Fernández-Castellanos de la Torre-Whitfield');
    app(LearnerRecords::class)->enroll('learner', 'course');
    app(LearnerRecords::class)->completeCourse('learner', 'course');
});

afterEach(function (): void {
    // Remove the test's content
    (new Filesystem)->deleteDirectory($this->directory);
});

it('renders a tagged PDF with its language set and its title shown', function (): void {
    // Render the certificate and read the stored file
    $certificate = IssuedCertificate::query()->sole();
    $pdf = (string) CertificateDocument::disk()->get(app(CertificateDocument::class)->pdf($certificate));

    // Expect a PDF marked as tagged, with a structure tree of a heading and paragraphs
    expect($pdf)->toStartWith('%PDF-')
        ->toContain('/StructTreeRoot')
        ->toContain("/MarkInfo <</Type /MarkInfo\n/Marked true")
        ->toContain('/S /H1')
        ->toContain('/S /P');

    // Expect the language, and the title shown in place of the file name
    expect($pdf)->toContain('/Lang (en)')
        ->toContain('/DisplayDocTitle true')
        ->and(pdfTitle($pdf))->toBe('Certificate of Completion: '.$certificate->course_title);
});

it('reads a PDF title in either form Chromium writes', function (string $pdf, ?string $title): void {
    // Expect a literal string unescaped, UTF-16 hex decoded, and no title as null
    expect(pdfTitle($pdf))->toBe($title);
})->with([
    'literal' => ['/Title (Course \\(one\\) \\\\ two)', 'Course (one) \\ two'],
    'hex' => ['/Title <FEFF00D6006400650067>', 'Ödeg'],
    'none' => ['/Author (x)', null],
]);

/**
 * The document title in a PDF's info dictionary, as Chromium writes it: a
 * literal string for ASCII, or UTF-16BE hex with a byte order mark otherwise.
 *
 * @param  string  $pdf  The PDF's bytes.
 * @return ?string The title, or null when the PDF has none.
 */
function pdfTitle(string $pdf): ?string
{
    if (preg_match('/\/Title\s*<FEFF([0-9A-Fa-f]*)>/', $pdf, $hex) === 1) {
        return mb_convert_encoding((string) hex2bin($hex[1]), 'UTF-8', 'UTF-16BE');
    }

    if (preg_match('/\/Title\s*\(((?:\\\\.|[^\\\\)])*)\)/s', $pdf, $literal) === 1) {
        return (string) preg_replace('/\\\\(.)/s', '$1', $literal[1]);
    }

    return null;
}
