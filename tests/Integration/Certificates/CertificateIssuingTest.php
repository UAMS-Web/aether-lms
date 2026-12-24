<?php

declare(strict_types=1);

// cspell:ignore María Ñúñez Ödegård ABCDEFGHJKMNPQRSTVWXYZ

use Illuminate\Database\QueryException;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use UAMSWeb\Aether\Lms\Certificates\CertificateIssuer;
use UAMSWeb\Aether\Lms\Certificates\Certificates;
use UAMSWeb\Aether\Lms\Events\CertificateIssued;
use UAMSWeb\Aether\Lms\Events\CourseCompleted;
use UAMSWeb\Aether\Lms\Records\Enrollment;
use UAMSWeb\Aether\Lms\Records\IssuedCertificate;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;

/**
 * Completing a course with a certificate template issues the learner one
 * certificate, holding the name, course title and completion date as they were.
 *
 * @command  vendor/bin/pest tests/Integration/Certificates/CertificateIssuingTest.php
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Give the test its content, a free course with a template, and a learner enrolled in it
    $this->directory = certificateContent();
    enrollmentCourse('course', 'free');
    certificateTemplate('template', 'course');
    certificateLearner('learner', 'María José Ñúñez-Ödegård');
    app(LearnerRecords::class)->enroll('learner', 'course');
    Event::fake([CertificateIssued::class]);
});

afterEach(function (): void {
    // Remove the test's content
    (new Filesystem)->deleteDirectory($this->directory);
});

it('issues one certificate when the completion is announced twice', function (): void {
    // Complete the course, complete it again, and announce the completion a second time
    $records = app(LearnerRecords::class);
    $enrollment = mustBe(Enrollment::class, $records->completeCourse('learner', 'course'), 'the completed enrollment');
    $records->completeCourse('learner', 'course');
    event(new CourseCompleted($enrollment));

    // Expect one certificate and one event
    expect(IssuedCertificate::query()->count())->toBe(1);
    Event::assertDispatchedTimes(CertificateIssued::class, 1);
});

it('keeps what the certificate says as it was when it was issued', function (): void {
    // Complete the course, then rename the learner and the course
    $enrollment = mustBe(Enrollment::class, app(LearnerRecords::class)->completeCourse('learner', 'course'), 'the completed enrollment');
    $certificate = IssuedCertificate::query()->sole();
    certificateLearner('learner', 'Someone Else');
    certificateRetitle('course', 'Renamed');

    // Expect the name, title, date, template and a code of the code alphabet, unchanged after the renames that took effect
    expect(mustBe(StatamicEntry::class, Entry::find('course'), 'the course')->value('title'))->toBe('Renamed');
    $certificate->refresh();
    expect($certificate->learner_name)->toBe('María José Ñúñez-Ödegård')
        ->and($certificate->course_title)->toBe('course')
        ->and($certificate->completed_at->equalTo(mustBe(DateTimeInterface::class, $enrollment->completed_at, 'the completion date')))->toBeTrue()
        ->and($certificate->template_id)->toBe('template')
        ->and($certificate->code)->toMatch('/^[0-9ABCDEFGHJKMNPQRSTVWXYZ]{12}$/')
        ->and($certificate->path)->toBeNull();
});

it("issues in the learner's email address when they have no name", function (): void {
    // Complete the course as a learner with no name
    certificateLearner('nameless', null);
    app(LearnerRecords::class)->enroll('nameless', 'course');
    app(LearnerRecords::class)->completeCourse('nameless', 'course');

    // Expect their email address as the name
    expect(IssuedCertificate::query()->where('user_id', 'nameless')->value('learner_name'))->toBe('nameless@example.test');
});

it('issues nothing for a course without a published template, or with certificates off', function (string $case): void {
    // Take away the course's template, or switch a feature off
    if (str_ends_with($case, 'template')) {
        certificateTemplate('template', $case === 'no template' ? 'other' : 'course', published: false);
    } else {
        config()->set('aether-lms.features.'.strtok($case, ' '), false);
    }

    // Complete the course
    app(LearnerRecords::class)->completeCourse('learner', 'course');

    // Expect no certificate and no event
    expect(IssuedCertificate::query()->count())->toBe(0);
    Event::assertNotDispatched(CertificateIssued::class);
})->with(['no template', 'draft template', 'certificates off', 'structure off']);

it('completes the course and issues nothing on a site without the certificate collection', function (): void {
    // Delete the collection, as on a site that has not run the install command since upgrading
    mustBe(StatamicCollection::class, Collection::find(Certificates::COLLECTION), 'the certificate collection')->delete();

    // Complete the course
    app(LearnerRecords::class)->completeCourse('learner', 'course');

    // Expect the course complete, and no certificate
    expect(Enrollment::query()->where('user_id', 'learner')->sole()->completed_at)->not->toBeNull()
        ->and(IssuedCertificate::query()->count())->toBe(0);
});

it('completes the course and logs, rather than failing, when the certificate cannot be issued', function (): void {
    // Take the table away, so the insert fails
    $log = Log::spy();
    Schema::drop('lms_certificate_issued');

    // Complete the course
    app(LearnerRecords::class)->completeCourse('learner', 'course');

    // Expect the course complete, and the failure logged with who and what
    expect(Enrollment::query()->where('user_id', 'learner')->sole()->completed_at)->not->toBeNull();
    $log->shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => $message === 'Aether LMS could not issue a certificate.'
        && $context['user_id'] === 'learner' && $context['course_id'] === 'course' && $context['error'] !== '');
});

it('issues a course title and name longer than 255 characters in full', function (): void {
    // Give the course and the learner long values, and complete it
    $title = str_repeat('A long course title ', 16);
    $name = str_repeat('Name ', 60);
    certificateRetitle('course', $title);
    certificateLearner('learner', $name);
    app(LearnerRecords::class)->completeCourse('learner', 'course');

    // Expect both whole
    $certificate = IssuedCertificate::query()->sole();
    expect(strlen($title))->toBeGreaterThan(255)
        ->and($certificate->course_title)->toBe(trim($title))
        ->and($certificate->learner_name)->toBe(trim($name));
});

it('keeps one certificate per learner and course, and one per code, in the table itself', function (string $clash): void {
    // Issue one, then insert a second row past the issuer that repeats the learner and course, or the code
    app(LearnerRecords::class)->completeCourse('learner', 'course');
    $row = IssuedCertificate::query()->sole()->getAttributes();
    unset($row['id']);
    $row = $clash === 'learner and course' ? [...$row, 'code' => 'ZZZZZZZZZZZZ'] : [...$row, 'user_id' => 'other'];

    // Expect the database to refuse it
    expect(fn () => IssuedCertificate::query()->insert($row))->toThrow(QueryException::class);
})->with(['learner and course', 'code']);

it('issues nothing for an enrollment that is not complete', function (): void {
    // Ask for the certificate of an enrollment not yet complete
    $enrollment = Enrollment::query()->where('user_id', 'learner')->sole();

    // Expect none
    expect(app(CertificateIssuer::class)->issue($enrollment))->toBeNull()
        ->and(IssuedCertificate::query()->count())->toBe(0);
});

it('issues nothing, and says which learner, when the learner no longer exists', function (): void {
    // Complete the course for a learner who was never saved
    $log = Log::spy();
    app(LearnerRecords::class)->enroll('ghost', 'course');
    app(LearnerRecords::class)->completeCourse('ghost', 'course');

    // Expect no certificate, and a warning naming the learner and course
    expect(IssuedCertificate::query()->count())->toBe(0);
    $log->shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => str_contains($message, 'no certificate')
        && $context === ['user_id' => 'ghost', 'course_id' => 'course']);
});

it('uses the first template by id when two name the course', function (): void {
    // Save a second template for the course, whose id sorts first
    certificateTemplate('a-template', 'course');

    // Complete the course
    app(LearnerRecords::class)->completeCourse('learner', 'course');

    // Expect the certificate to come from the first by id
    expect(IssuedCertificate::query()->sole()->template_id)->toBe('a-template');
});

it('finds a certificate by its code however a reader typed it, and nothing for any other code', function (): void {
    // Complete the course
    app(LearnerRecords::class)->completeCourse('learner', 'course');
    $code = IssuedCertificate::query()->sole()->code;
    $issuer = app(CertificateIssuer::class);

    // Expect the code found in lower case and with dashes and spaces, and nothing for a code of another length or unknown
    $typed = strtolower(substr($code, 0, 4)).'- '.substr($code, 4, 4).' -'.substr($code, 8);
    expect($issuer->byCode($typed)?->code)->toBe($code)
        ->and($issuer->byCode($code.'0'))->toBeNull()
        ->and($issuer->byCode(substr($code, 1)))->toBeNull()
        ->and($issuer->byCode($code === '000000000000' ? '111111111111' : '000000000000'))->toBeNull();
});
