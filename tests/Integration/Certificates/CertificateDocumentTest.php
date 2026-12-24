<?php

declare(strict_types=1);

// cspell:ignore Certificado María Ñúñez Ödegård

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Antlers;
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

/**
 * Issue a certificate completed at 8 PM on December 24, 2026, Central time, which is 02:00 on December 25 in UTC.
 *
 * @return IssuedCertificate The certificate.
 */
function issuedOnChristmasEve(): IssuedCertificate
{
    certificateTemplate('template', 'course');
    certificateLearner('learner', 'Learner');
    Date::setTestNow('2026-12-25 02:00:00');
    app(LearnerRecords::class)->enroll('learner', 'course');
    app(LearnerRecords::class)->completeCourse('learner', 'course');
    Date::setTestNow();

    return IssuedCertificate::query()->sole();
}

it('prints the completion date in the configured timezone', function (string $zone, string $expected): void {
    // A name outside PHP's list is accepted only where this PHP's timezone database knows it
    try {
        new DateTimeZone($zone);
    } catch (Exception) {
        $this->markTestSkipped("This PHP does not accept {$zone} as a timezone.");
    }

    // Set the zone, and complete the course at 8 PM Central on December 24
    config()->set('aether-lms.certificates.timezone', $zone);
    $certificate = issuedOnChristmasEve();

    // Expect the date in that zone, on the certificate, the verification page and the learner's tag alike
    expect($certificate->timezone)->toBe($zone)
        ->and(app(CertificateDocument::class)->html($certificate))->toContain('<span class="lms-certificate-date">'.$expected.'</span>')
        ->and(CertificateDocument::date($certificate, CertificateDocument::lang($certificate)))->toBe($expected);
    $this->get('/!/aether-lms/certificates/'.$certificate->code)->assertOk()->assertSee('<dd lang="en">'.$expected.'</dd>', false);
    $this->actingAs(certificateLearner('learner', 'Learner'));
    expect((string) Antlers::parse('{{ lms_dashboard }}{{ certificates }}{{ completed_on }}|{{ completed_date }}{{ /certificates }}{{ /lms_dashboard }}', [], trusted: true))
        ->toBe($expected.'|'.Date::parse($expected)->format('Y-m-d'));
})->with([
    'Central' => ['America/Chicago', 'December 24, 2026'],
    "a name outside PHP's list" => ['america/chicago', 'December 24, 2026'],
    'UTC' => ['UTC', 'December 25, 2026'],
]);

it('keeps the zone a certificate was issued in when the setting changes', function (): void {
    // Issue in Central time, then move the setting to UTC
    config()->set('aether-lms.certificates.timezone', 'America/Chicago');
    $certificate = issuedOnChristmasEve();
    config()->set('aether-lms.certificates.timezone', 'UTC');

    // Expect the date as issued
    expect(app(CertificateDocument::class)->html($certificate->refresh()))->toContain('December 24, 2026');
});

it("prints the application's timezone, with a warning naming the value, when the setting is not a timezone", function (): void {
    // Name a zone PHP does not know
    $log = Log::spy();
    config()->set('aether-lms.certificates.timezone', 'America/Nowhere');
    $certificate = issuedOnChristmasEve();

    // Expect the application's zone kept and printed, and the bad value logged
    expect($certificate->timezone)->toBe('UTC')
        ->and(app(CertificateDocument::class)->html($certificate))->toContain('December 25, 2026');
    $log->shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => str_contains($message, 'aether-lms.certificates.timezone') && $context === ['timezone' => 'America/Nowhere']);
});

it('prints a certificate issued before the zone and language were kept as it always printed', function (): void {
    // Issue in Central time, then clear what this change keeps, as a row written before it has neither
    config()->set('aether-lms.certificates.timezone', 'America/Chicago');
    $certificate = issuedOnChristmasEve();
    IssuedCertificate::query()->whereKey($certificate->id)->update(['lang' => null, 'timezone' => null]);
    $certificate->refresh();

    // Expect the application's zone and the course's site language, as before this change
    expect(app(CertificateDocument::class)->html($certificate))->toContain('<html lang="en">')->toContain('December 25, 2026');
});

it("prints a certificate whose kept zone PHP no longer knows in the application's timezone, saying so", function (): void {
    // Issue in Central time, then store a zone PHP does not know, as a later timezone database might leave one
    config()->set('aether-lms.certificates.timezone', 'America/Chicago');
    $certificate = issuedOnChristmasEve();
    IssuedCertificate::query()->whereKey($certificate->id)->update(['timezone' => 'America/Gone']);
    $log = Log::spy();

    // Expect the application's zone, and a warning naming the certificate and the zone
    expect(app(CertificateDocument::class)->html($certificate->refresh()))->toContain('December 25, 2026');
    $log->shouldHaveReceived('warning')->withArgs(fn (string $message, array $context): bool => str_contains($message, 'the timezone it was issued in') && $context === ['code' => $certificate->code, 'timezone' => 'America/Gone']);
});
