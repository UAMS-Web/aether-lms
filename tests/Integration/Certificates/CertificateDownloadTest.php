<?php

declare(strict_types=1);

// cspell:ignore María Ñúñez Ödegård

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use UAMSWeb\Aether\Lms\Certificates\CertificateDocument;
use UAMSWeb\Aether\Lms\Records\IssuedCertificate;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;
use UAMSWeb\Aether\Lms\Tests\Support\FakeCertificateRenderer;

/**
 * `GET /!/aether-lms/certificates/{code}/download` sends the certificate's PDF to
 * its learner and to staff only, rendering it once and storing it.
 *
 * @command  vendor/bin/pest tests/Integration/Certificates/CertificateDownloadTest.php
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Give the test its content, a course with a template, and a learner who completed it
    $this->directory = certificateContent();
    $this->renderer = certificateRenderer();
    enrollmentCourse('course', 'free');
    certificateTemplate('template', 'course');
    $this->learner = certificateLearner('learner', 'María José Ñúñez-Ödegård');
    app(LearnerRecords::class)->enroll('learner', 'course');
    app(LearnerRecords::class)->completeCourse('learner', 'course');

    $this->certificate = IssuedCertificate::query()->sole();
    $this->url = "/!/aether-lms/certificates/{$this->certificate->code}/download";
});

afterEach(function (): void {
    // Remove the test's content
    (new Filesystem)->deleteDirectory($this->directory);
});

it('sends the learner their certificate as a private PDF download', function (): void {
    // Download as the learner
    $response = $this->actingAs($this->learner)->get($this->url);

    // Expect the PDF, named for the course, never cached
    $response->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertDownload('course-certificate.pdf');
    expect($response->streamedContent())->toBe(FakeCertificateRenderer::PDF)
        ->and((string) $response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
});

it("sends staff any learner's certificate", function (): void {
    // Download as a super user who is not the learner
    $response = $this->actingAs(enrollmentUser('staff', super: true))->get($this->url);

    // Expect the PDF
    $response->assertOk()->assertDownload();
});

it('refuses another learner and a visitor', function (string $who): void {
    // Download as someone else, or signed out
    if ($who === 'another learner') {
        $this->actingAs(certificateLearner('other', 'Other'));
    }

    $response = $this->get($this->url);

    // Expect a refusal, and nothing rendered
    $response->assertForbidden();

    expect($this->renderer->rendered)->toBe([]);
})->with(['another learner', 'a visitor']);

it('finds no certificate for an unknown code, or with certificates off', function (bool $enabled): void {
    // Set the feature switch
    config()->set('aether-lms.features.certificates', $enabled);

    // Download an unknown code, or a real one with the feature off
    $url = $enabled ? '/!/aether-lms/certificates/000000000000/download' : $this->url;
    $response = $this->actingAs($this->learner)->get($url);

    // Expect not found
    $response->assertNotFound();
})->with(['unknown code' => true, 'certificates off' => false]);

it('renders the PDF on the first download, stores it, and serves the stored file after', function (): void {
    // Download twice
    $this->actingAs($this->learner)->get($this->url)->assertOk();
    $this->actingAs($this->learner)->get($this->url)->assertOk();

    // Expect one render, stored where the row says
    $path = CertificateDocument::path($this->certificate);
    expect($this->renderer->rendered)->toHaveCount(1)
        ->and($this->certificate->refresh()->path)->toBe($path)
        ->and(CertificateDocument::disk()->get($path))->toBe(FakeCertificateRenderer::PDF);
});

it('renders the PDF again when the stored file is gone', function (): void {
    // Download, delete the stored file, and download again
    $this->actingAs($this->learner)->get($this->url)->assertOk();
    CertificateDocument::disk()->delete(CertificateDocument::path($this->certificate));
    $this->actingAs($this->learner)->get($this->url)->assertOk();

    // Expect a second render
    expect($this->renderer->rendered)->toHaveCount(2);
});

it("answers 503 and logs the certificate's code when the PDF cannot be rendered", function (): void {
    // Make every render fail, and download
    $this->renderer->fail = true;
    $log = Log::spy();
    $response = $this->actingAs($this->learner)->get($this->url);

    // Expect the failure explained, logged with the code, and nothing stored
    $response->assertStatus(503)->assertSee('could not be prepared')->assertSee('is issued and safe')->assertHeader('Retry-After', '60');
    expect((string) $response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
    $log->shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => str_contains($message, 'could not render')
        && $context['code'] === $this->certificate->code
        && $context['error'] === 'The fake renderer was told to fail.');
    expect($this->certificate->refresh()->path)->toBeNull()
        ->and(CertificateDocument::disk()->exists(CertificateDocument::path($this->certificate)))->toBeFalse();
});

it('serves the file a concurrent first download stored while this one waited, rendering nothing', function (): void {
    // Read the certificate, then let another request render and store it first
    $stale = IssuedCertificate::query()->sole();
    $document = app(CertificateDocument::class);
    $path = $document->pdf(IssuedCertificate::query()->sole());
    $this->renderer->rendered = [];

    // Ask for the PDF with the copy read before it was stored
    expect($stale->path)->toBeNull()
        ->and($document->pdf($stale))->toBe($path)
        ->and($this->renderer->rendered)->toBe([]);
});

it('releases the render lock, so a certificate whose file was deleted renders again at once', function (): void {
    // Render once, delete the file, and render again
    $document = app(CertificateDocument::class);
    $path = $document->pdf($this->certificate);
    CertificateDocument::disk()->delete($path);

    // Expect a second render, without waiting on the first's lock
    $started = microtime(true);
    expect($document->pdf($this->certificate->refresh()))->toBe($path)
        ->and($this->renderer->rendered)->toHaveCount(2)
        ->and(microtime(true) - $started)->toBeLessThan(2.0);
});
