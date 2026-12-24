<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\Site;
use UAMSWeb\Aether\Lms\Certificates\Certificates;
use UAMSWeb\Aether\Lms\Records\IssuedCertificate;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;

/**
 * On a multi-site install a template's course may be picked in another site,
 * which stores the localization's id; completing the course still issues it.
 *
 * @command  vendor/bin/pest tests/Integration/Certificates/LocalizedCertificateTest.php
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    // Serve two sites, which Statamic serves only in Pro, and localize a course into French
    config(['statamic.system.multisite' => true, 'statamic.editions.pro' => true]);
    Site::setSites([
        'en' => ['name' => 'English', 'url' => '/', 'locale' => 'en_US'],
        'fr' => ['name' => 'French', 'url' => '/fr/', 'locale' => 'fr_FR'],
    ]);
    $this->directory = certificateContent();
    foreach (['lms_courses', Certificates::COLLECTION] as $handle) {
        $collection = mustBe(StatamicCollection::class, Collection::findByHandle($handle), $handle);
        $collection->sites(['en', 'fr']);
        $collection->save();
    }

    enrollmentCourse('course', 'free');
    $localization = mustBe(Entry::class, mustBe(Entry::class, Entries::find('course'), 'course')->makeLocalization('fr'), 'course in French');
    $localization->id('course-fr');
    $localization->published(true);
    $localization->save();
    certificateLearner('learner', 'Learner');
    app(LearnerRecords::class)->enroll('learner', 'course');
});

afterEach(function (): void {
    (new Filesystem)->deleteDirectory(mustBeString($this->directory, 'the content directory'));
});

it("issues the certificate of a template that names the course's localization", function (): void {
    // Name the French course in the template, and complete the course
    certificateTemplate('template', 'course-fr');
    app(LearnerRecords::class)->completeCourse('learner', 'course');

    // Expect a certificate for the course itself
    expect(IssuedCertificate::query()->sole()->course_id)->toBe('course');
});
