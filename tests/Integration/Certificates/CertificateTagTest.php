<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Statamic\Facades\Antlers;
use UAMSWeb\Aether\Lms\Enrollment\EnrollmentGuard;
use UAMSWeb\Aether\Lms\Records\IssuedCertificate;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;

/**
 * `{{ lms_certificate }}` gives the signed-in user their certificate for a course:
 * its download and verification addresses, or nothing when they have none.
 *
 * @command  vendor/bin/pest tests/Integration/Certificates/CertificateTagTest.php
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Give the test its content, and a learner who completed a course with a template on a known date
    $this->directory = certificateContent();
    enrollmentCourse('course', 'free');
    certificateTemplate('template', 'course');
    $this->learner = certificateLearner('learner', 'Learner');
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

/**
 * Render a template on a page with the given id.
 *
 * @param  string  $template  The Antlers template.
 * @param  string  $page  The page's entry id.
 * @return string The output.
 */
function renderCertificateTag(string $template, string $page = 'course'): string
{
    return (string) Antlers::parse($template, ['id' => $page], trusted: true);
}

it('gives the learner their certificate on the course, a lesson or a topic, and marks the page per user', function (string $page): void {
    // Render the pair and the single tag as the learner
    $this->actingAs($this->learner);
    $pair = renderCertificateTag('{{ lms_certificate }}{{ if issued }}{{ code }}|{{ completed_on }}|{{ download_url }}|{{ verify_url }}{{ /if }}{{ /lms_certificate }}', $page);

    // Expect each value, the download address alone, and the page marked per user
    $base = 'http://localhost/!/aether-lms/certificates/'.$this->code;
    expect($pair)->toBe("{$this->code}|December 24, 2026|{$base}/download|{$base}")
        ->and(renderCertificateTag('{{ lms_certificate }}', $page))->toBe("{$base}/download")
        ->and(request()->attributes->get(EnrollmentGuard::PER_USER))->toBeTrue();
})->with(['course', 'course-lesson', 'course-topic']);

it('names a course by its parameter', function (): void {
    // Render on another page, naming the course
    $this->actingAs($this->learner);

    // Expect the certificate
    expect(renderCertificateTag('{{ lms_certificate course="course" }}', 'elsewhere'))->toEndWith("/{$this->code}/download");
});

it('gives a user without a certificate, and a visitor, nothing issued', function (bool $signedIn): void {
    // Render as another learner, or signed out
    if ($signedIn) {
        $this->actingAs(certificateLearner('other', 'Other'));
    }

    // Expect nothing issued and no address
    expect(renderCertificateTag('{{ lms_certificate }}{{ if issued }}yes{{ else }}no{{ /if }}{{ /lms_certificate }}'))->toBe('no')
        ->and(renderCertificateTag('{{ lms_certificate }}'))->toBe('');
})->with(['another learner' => true, 'a visitor' => false]);

it('renders nothing with certificates off, or off a course', function (string $case): void {
    // Switch the feature off, or render on a page that is not a course
    $this->actingAs($this->learner);
    $page = $case === 'not a course' ? 'elsewhere' : 'course';
    if ($case === 'certificates off') {
        config()->set('aether-lms.features.certificates', false);
    }

    // Expect nothing, and the page left cacheable
    expect(renderCertificateTag('{{ lms_certificate }}x{{ /lms_certificate }}', $page))->toBe('')
        ->and(request()->attributes->get(EnrollmentGuard::PER_USER))->toBeNull();
})->with(['certificates off', 'not a course']);

it('issues the certificate a completed course has none of, dated when the course was completed', function (): void {
    // Lose the certificate, as when issuing failed or the template came later, and view the course weeks after
    IssuedCertificate::query()->delete();
    Date::setTestNow('2027-01-15 09:00:00');
    $this->actingAs($this->learner);

    // Expect a certificate issued now, carrying the completion date
    expect(renderCertificateTag('{{ lms_certificate }}{{ completed_on }}{{ /lms_certificate }}'))->toBe('December 24, 2026');
    $certificate = IssuedCertificate::query()->sole();
    expect($certificate->issued_at->toDateString())->toBe('2027-01-15');
    Date::setTestNow();
});

it('issues nothing to a learner enrolled who has not completed the course', function (): void {
    // Enroll another learner without completing
    $this->actingAs(certificateLearner('other', 'Other'));
    app(LearnerRecords::class)->enroll('other', 'course');

    // Expect nothing issued
    expect(renderCertificateTag('{{ lms_certificate }}'))->toBe('')
        ->and(IssuedCertificate::query()->where('user_id', 'other')->exists())->toBeFalse();
});
