<?php

declare(strict_types=1);

use Statamic\Auth\File\User;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry as Entries;
use UAMSWeb\Aether\Lms\Certificates\CertificateRenderer;
use UAMSWeb\Aether\Lms\Certificates\Certificates;
use UAMSWeb\Aether\Lms\Tests\Support\FakeCertificateRenderer;

/**
 * Give a certificate test its own content, users and certificate disk, a
 * certificate collection, and a fake renderer, read with {@see certificateRenderer()}.
 *
 * @return string The directory, which the test deletes when it is done.
 */
function certificateContent(): string
{
    // Give the test its content and users, and the certificate collection
    $directory = enrollmentContent();
    enrollmentGroups($directory);
    $collection = mustBe(StatamicCollection::class, Collection::make(Certificates::COLLECTION), 'the certificate collection');
    $collection->title(Certificates::TITLE);
    $collection->save();

    // Store certificates in the test's own directory
    config()->set('filesystems.disks.aether-lms-test', ['driver' => 'local', 'root' => "{$directory}/disk"]);
    config()->set('aether-lms.certificates.disk', 'aether-lms-test');

    // Render with a fake
    $renderer = new FakeCertificateRenderer;
    app()->instance(CertificateRenderer::class, $renderer);

    return $directory;
}

/**
 * The fake renderer {@see certificateContent()} bound.
 *
 * @return FakeCertificateRenderer The renderer.
 */
function certificateRenderer(): FakeCertificateRenderer
{
    return mustBe(FakeCertificateRenderer::class, app(CertificateRenderer::class), 'the fake certificate renderer');
}

/**
 * Save a certificate template naming a course.
 *
 * @param  string  $id  The template id.
 * @param  string  $course  The course id.
 * @param  array<string, mixed>  $data  More field values.
 * @param  bool  $published  Whether the template is published.
 * @return Entry The template.
 */
function certificateTemplate(string $id, string $course, array $data = [], bool $published = true): Entry
{
    // Save it, then set every value, since the entry helper keeps the id as the title
    $template = outlineEntry(Certificates::COLLECTION, $id, published: $published);
    $template->data(array_merge(['title' => 'Certificate of Completion', 'course' => $course], $data));
    $template->save();

    return $template;
}

/**
 * Give a saved entry a title.
 *
 * @param  string  $id  The entry id.
 * @param  string  $title  The title.
 */
function certificateRetitle(string $id, string $title): void
{
    $entry = mustBe(Entry::class, Entries::find($id), "entry {$id}");
    $entry->set('title', $title);
    $entry->save();
}

/**
 * A front-end user saved with a name, so the issuer finds them.
 *
 * @param  string  $id  The user id.
 * @param  ?string  $name  The user's name, or null for none.
 * @param  bool  $super  Whether the user is a super user.
 * @return User The user.
 */
function certificateLearner(string $id, ?string $name, bool $super = false): User
{
    $user = enrollmentUser($id, $super);
    if ($name !== null) {
        $user->set('name', $name);
    }

    $user->save();

    return $user;
}
