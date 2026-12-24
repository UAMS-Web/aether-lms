<?php

declare(strict_types=1);

// cspell:ignore décembre

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as Entries;
use Statamic\Facades\Site;
use UAMSWeb\Aether\Lms\Certificates\CertificateDocument;
use UAMSWeb\Aether\Lms\Certificates\Certificates;
use UAMSWeb\Aether\Lms\Records\IssuedCertificate;
use UAMSWeb\Aether\Lms\Records\LearnerRecords;

/**
 * On a multi-site install a template's course may be picked in another site,
 * which stores the localization's id; completing the course still issues it, in
 * the language of the localization the learner completed.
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
        'none' => ['name' => 'No language', 'url' => '/none/', 'locale' => 'de_DE', 'lang' => ''],
    ]);
    $this->directory = certificateContent();
    foreach (['lms_courses', Certificates::COLLECTION] as $handle) {
        $collection = mustBe(StatamicCollection::class, Collection::findByHandle($handle), $handle);
        $collection->sites(['en', 'fr', 'none']);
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

/**
 * Complete the course with the given site current, as a learner finishing its last lesson on that site's page does.
 *
 * @param  string  $site  The site handle.
 * @return IssuedCertificate The certificate issued.
 */
function completedIn(string $site): IssuedCertificate
{
    certificateTemplate('template', 'course');
    Site::setCurrent($site);
    Date::setTestNow('2026-12-24 15:00:00');
    app(LearnerRecords::class)->completeCourse('learner', 'course');
    Date::setTestNow();
    Site::setCurrent('en');

    return IssuedCertificate::query()->sole();
}

it('writes the certificate in the language of the localization the learner completed', function (string $site, string $lang, string $date): void {
    $certificate = completedIn($site);

    // Expect the language kept, and the document and its date in it
    expect($certificate->lang)->toBe($lang)
        ->and(app(CertificateDocument::class)->html($certificate))->toContain('<html lang="'.$lang.'">')->toContain('<span class="lms-certificate-date">'.$date.'</span>');
})->with([
    'the French localization' => ['fr', 'fr', 'décembre 24, 2026'],
    'the origin course' => ['en', 'en', 'December 24, 2026'],
]);

it("falls back to the origin's language when the localization's site names none, or the localization is not live", function (string $site): void {
    // Localize the course into a site that names no language, and unpublish the French course
    $localization = mustBe(Entry::class, mustBe(Entry::class, Entries::find('course'), 'course')->makeLocalization('none'), 'course in the site with no language');
    $localization->id('course-none');
    $localization->published(true);
    $localization->save();

    $french = mustBe(Entry::class, Entries::find('course-fr'), 'course in French');
    $french->published(false);
    $french->save();

    // Expect the origin's language
    expect(completedIn($site)->lang)->toBe('en');
})->with(['a site with no language' => 'none', 'a draft localization' => 'fr']);
