<?php

declare(strict_types=1);

// cspell:ignore Certificado María Ñúñez Ödegård

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Entry as Entries;
use UAMSWeb\Aether\Lms\Certificates\CertificateDocument;
use UAMSWeb\Aether\Lms\Records\IssuedCertificate;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;

/**
 * A certificate's HTML merges the learner's name, the course title and the
 * completion date into its template, escaped, with the language and title that
 * make its PDF accessible.
 *
 * @command  vendor/bin/pest tests/Integration/Certificates/CertificateDocumentTest.php
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Give the test its content and a course with a template
    $this->directory = certificateContent();
    enrollmentCourse('course', 'free');
    certificateRetitle('course', 'Interprofessional Communication');
});

afterEach(function (): void {
    // Remove the test's content
    (new Filesystem)->deleteDirectory($this->directory);
});

/**
 * Issue a certificate to a learner of the given name, completed on December 24, 2026.
 *
 * @param  string  $name  The learner's name.
 * @return IssuedCertificate The certificate.
 */
function issuedTo(string $name): IssuedCertificate
{
    certificateLearner('learner', $name);
    Date::setTestNow('2026-12-24 15:00:00');
    app(LearnerRecords::class)->enroll('learner', 'course');
    app(LearnerRecords::class)->completeCourse('learner', 'course');
    Date::setTestNow();

    return IssuedCertificate::query()->sole();
}

it('merges the name, title and date, with non-ASCII characters intact, into an accessible document', function (): void {
    // Issue to a learner with a non-ASCII name, from a template with its own heading and body
    certificateTemplate('template', 'course', ['title' => 'Certificado', 'body' => "Awarded to\n\n{learner_name}\n\nfor {course_title}\non {completion_date}"]);
    $html = app(CertificateDocument::class)->html(issuedTo('María José Ñúñez-Ödegård'));

    // Expect the language, the title, the heading, and each paragraph with its values merged
    expect($html)->toContain('<html lang="en">')
        ->toContain('<title>Certificado: Interprofessional Communication</title>')
        ->toContain('<h1>Certificado</h1>')
        ->toContain('<p>Awarded to</p>')
        ->toContain('<p><span class="lms-certificate-learner">María José Ñúñez-Ödegård</span></p>')
        ->toContain('<p>for <span class="lms-certificate-course">Interprofessional Communication</span><br>'."\n".'on <span class="lms-certificate-date">December 24, 2026</span></p>')
        ->toContain('<meta charset="utf-8">');
});

it('escapes a name carrying markup, and prints a placeholder inside a name as typed', function (): void {
    // Issue to a learner whose name holds markup and a placeholder
    certificateTemplate('template', 'course');
    $html = app(CertificateDocument::class)->html(issuedTo('<b>Bold</b> {course_title} & Co'));

    // Expect the markup escaped and the placeholder not replaced
    expect($html)->toContain('<span class="lms-certificate-learner">&lt;b&gt;Bold&lt;/b&gt; {course_title} &amp; Co</span>')
        ->not->toContain('<b>Bold</b>');
});

it('uses the default heading and body when the template is gone or empty', function (string $case): void {
    // Issue, then delete the template or empty its fields
    certificateTemplate('template', 'course');
    $certificate = issuedTo('Learner');
    if ($case === 'deleted') {
        mustBe(StatamicEntry::class, Entries::find('template'), 'the template')->delete();
    } else {
        certificateTemplate('template', 'course', ['title' => '  ', 'body' => '']);
    }

    // Expect the defaults
    $html = app(CertificateDocument::class)->html($certificate);
    expect($html)->toContain('<h1>Certificate of Completion</h1>')
        ->toContain('<p>This certifies that</p>')
        ->toContain('<p>Completed on <span class="lms-certificate-date">December 24, 2026</span></p>');
})->with(['deleted', 'empty']);

it('prints the date in the configured format', function (): void {
    // Set a date format, and issue
    config()->set('aether-lms.certificates.date_format', 'Y-m-d');
    certificateTemplate('template', 'course');

    // Expect the date in that format
    expect(app(CertificateDocument::class)->html(issuedTo('Learner')))->toContain('<span class="lms-certificate-date">2026-12-24</span>');
});

it('prints the verification code and where to check it', function (): void {
    // Issue
    certificateTemplate('template', 'course');
    $certificate = issuedTo('Learner');

    // Expect the code and the verification address
    expect(app(CertificateDocument::class)->html($certificate))
        ->toContain("Verification code {$certificate->code}, checked at http://localhost/!/aether-lms/certificates/{$certificate->code}");
});

it("uses the course's current template when the one that issued it was deleted", function (): void {
    // Issue, delete the template, and publish another for the course
    certificateTemplate('template', 'course', ['title' => 'First Heading']);
    $certificate = issuedTo('Learner');
    mustBe(StatamicEntry::class, Entries::find('template'), 'the template')->delete();
    certificateTemplate('replacement', 'course', ['title' => 'Replacement Heading']);

    // Expect the replacement's heading
    expect(app(CertificateDocument::class)->html($certificate))->toContain('<h1>Replacement Heading</h1>')
        ->not->toContain('First Heading');
});

it('prints the name and course title as issued, after both are renamed', function (): void {
    // Issue, then rename the course and the learner
    certificateTemplate('template', 'course');
    $certificate = issuedTo('Original Name');
    certificateRetitle('course', 'Renamed Course');
    certificateLearner('learner', 'Renamed Name');

    // Expect the issued values in the title and the body
    expect(app(CertificateDocument::class)->html($certificate))
        ->toContain('<title>Certificate of Completion: Interprofessional Communication</title>')
        ->toContain('<span class="lms-certificate-learner">Original Name</span>')
        ->not->toContain('Renamed');
});
