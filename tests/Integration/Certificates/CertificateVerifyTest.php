<?php

declare(strict_types=1);

// cspell:ignore María Ñúñez Ödegård

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use UAMSWeb\Aether\Lms\Records\IssuedCertificate;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;

/**
 * `GET /!/aether-lms/certificates/{code}` shows anyone whether a code is valid,
 * with the course and date and nothing about the learner.
 *
 * @command  vendor/bin/pest tests/Integration/Certificates/CertificateVerifyTest.php
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Give the test its content, and a learner who completed a course with a template on a known date
    $this->directory = certificateContent();
    enrollmentCourse('course', 'free');
    certificateTemplate('template', 'course');
    certificateLearner('learner', 'María José Ñúñez-Ödegård');
    Date::setTestNow('2026-12-24 15:00:00');
    app(LearnerRecords::class)->enroll('learner', 'course');
    app(LearnerRecords::class)->completeCourse('learner', 'course');
    Date::setTestNow();
    $this->code = IssuedCertificate::query()->sole()->code;
});

afterEach(function (): void {
    // Remove the test's content
    (new Filesystem)->deleteDirectory($this->directory);
});

it('shows a visitor that a code is valid, with the course and date and no personal data', function (): void {
    // Verify the code as a visitor, typed in lower case with a dash
    $typed = strtolower(substr($this->code, 0, 6)).'-'.substr($this->code, 6);
    $response = $this->get("/!/aether-lms/certificates/{$typed}");

    // Expect valid, the course and the date, never indexed, and no name, email address or user id
    $response->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertSee('is valid')
        ->assertSee($this->code)
        ->assertSee('course')
        ->assertSee('December 24, 2026')
        ->assertDontSee('María')
        ->assertDontSee('Ödegård')
        ->assertDontSee('@')
        ->assertDontSee('learner');
});

it('says no certificate has an unknown code, and finds none with certificates off', function (bool $enabled): void {
    // Set the feature switch, and verify an unknown code or the real one
    config()->set('aether-lms.features.certificates', $enabled);
    $code = $enabled ? '000000000000' : $this->code;
    $response = $this->get("/!/aether-lms/certificates/{$code}");

    // Expect not found, saying so, and nothing about the course
    $response->assertNotFound()->assertSee('No certificate has the code')->assertDontSee('December 24, 2026');
})->with(['unknown code' => true, 'certificates off' => false]);

it('prints an unknown code escaped and shortened', function (): void {
    // Verify a long code carrying markup
    $response = $this->get('/!/aether-lms/certificates/'.rawurlencode('<b>'.str_repeat('X', 60)));

    // Expect the markup escaped and the code cut to 32 characters
    $response->assertNotFound()
        ->assertDontSee('<B>', false)
        ->assertSee('&lt;B&gt;'.str_repeat('X', 29), false)
        ->assertDontSee(str_repeat('X', 30), false);
});

it('limits verifications to the configured requests a minute', function (): void {
    // Allow two a minute
    config()->set('aether-lms.certificates.requests_per_minute', 2);

    // Expect the third refused
    $this->get("/!/aether-lms/certificates/{$this->code}")->assertOk();
    $this->get("/!/aether-lms/certificates/{$this->code}")->assertOk();
    $this->get("/!/aether-lms/certificates/{$this->code}")->assertTooManyRequests();
    $this->get("/!/aether-lms/certificates/{$this->code}/download")->assertTooManyRequests();
});

it('shows the course title as issued, after the course is renamed', function (): void {
    // Rename the course after issuing
    certificateRetitle('course', 'Renamed Course');

    // Expect the issued title
    $this->get("/!/aether-lms/certificates/{$this->code}")->assertOk()->assertDontSee('Renamed Course');
});
