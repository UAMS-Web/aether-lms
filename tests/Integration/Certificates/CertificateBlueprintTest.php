<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Statamic\Assets\AssetContainer as StatamicAssetContainer;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Fields\Blueprint as StatamicBlueprint;
use Statamic\Fields\BlueprintRepository;
use Statamic\Fields\Field;
use UAMSWeb\Aether\Lms\Certificates\CertificateDocument;
use UAMSWeb\Aether\Lms\Certificates\Certificates;
use UAMSWeb\Aether\Lms\Features;

/**
 * The certificate blueprint the add-on serves, the logo field added when the
 * site has a container to pick it from, and the logo as the PDF embeds it.
 *
 * @command  vendor/bin/pest tests/Integration/Certificates/CertificateBlueprintTest.php
 */
beforeEach(function (): void {
    $this->contentDirectory = isolateContent();
});

afterEach(function (): void {
    File::deleteDirectory(mustBeString($this->contentDirectory, 'the content directory'));
});

/**
 * The served certificate blueprint, read as the Control Panel reads it.
 *
 * @return StatamicBlueprint The blueprint.
 */
function certificateBlueprint(): StatamicBlueprint
{
    $collection = mustBe(StatamicCollection::class, Collection::make(Certificates::COLLECTION), 'certificate collection');

    return mustBe(StatamicBlueprint::class, $collection->entryBlueprint('certificate'), 'certificate blueprint');
}

/**
 * Save an asset container on a local disk in the test's directory.
 *
 * @param  string  $directory  The test's content directory.
 * @param  string  $handle  The container handle, also the disk's name.
 * @return StatamicAssetContainer The container.
 */
function certificateContainer(string $directory, string $handle): StatamicAssetContainer
{
    config()->set("filesystems.disks.{$handle}", ['driver' => 'local', 'root' => "{$directory}/{$handle}"]);
    $container = mustBe(StatamicAssetContainer::class, AssetContainer::make($handle), "container {$handle}");
    $container->disk($handle);
    $container->save();

    return $container;
}

it('names one course, and replaces three placeholders in a body', function (): void {
    // Read the course and body fields
    $blueprint = certificateBlueprint();
    $course = mustBe(Field::class, $blueprint->field('course'), 'course field')->config();
    $body = mustBe(Field::class, $blueprint->field('body'), 'body field')->config();

    // Expect one course, and a default body using each placeholder
    expect($course['collections'] ?? null)->toBe(['lms_courses'])
        ->and($course['max_items'] ?? null)->toBe(1)
        ->and($body['default'] ?? null)->toBe(CertificateDocument::DEFAULT_BODY);
});

it('serves the certificate blueprint only when both the structure and certificates features are on', function (bool $structure, bool $certificates, bool $served): void {
    // Start from an empty blueprint repository with the switches set
    Blueprint::swap(new BlueprintRepository);
    config()->set('aether-lms.features.'.Features::STRUCTURE, $structure);
    config()->set('aether-lms.features.'.Features::CERTIFICATES, $certificates);

    // Register the blueprint
    $registered = Certificates::registerBlueprints();

    // Expect it registered only with both on
    expect($registered)->toBe($served)
        ->and(Blueprint::getAdditionalNamespaces()->all())->toBe($served ? ['collections.lms_certificates' => Certificates::blueprintPath()] : []);
})->with([
    'both on' => [true, true, true],
    'certificates off' => [true, false, false],
    'structure off' => [false, true, false],
]);

it("adds a logo field picking from the site's only container, or the configured one", function (array $containers, ?string $named, ?string $expected): void {
    // Save the containers, and name one in the config
    $directory = mustBeString($this->contentDirectory, 'the content directory');
    foreach ($containers as $handle) {
        certificateContainer($directory, mustBeString($handle, 'a container handle'));
    }

    if ($named !== null) {
        config()->set('aether-lms.certificates.logo_container', $named);
    }

    // Read the logo field
    $field = certificateBlueprint()->field('logo');
    $logo = $field instanceof Field ? $field : null;

    // Expect it only with a container, picking one image from it
    expect($logo instanceof Field ? $logo->config()['container'] ?? null : null)->toBe($expected);
    if ($logo instanceof Field) {
        expect($logo->config())->toMatchArray(['type' => 'assets', 'max_files' => 1, 'validate' => ['image']]);
    }
})->with([
    'no container' => [[], null, null],
    'one container' => [['images'], null, 'images'],
    'two, none named' => [['images', 'logos'], null, null],
    'two, one named' => [['images', 'logos'], 'logos', 'logos'],
    'a missing one named' => [['images'], 'gone', null],
]);

it("adds no logo field to another collection's blueprint", function (): void {
    // Save a container, and read the course blueprint
    certificateContainer($this->contentDirectory, 'images');
    $collection = mustBe(StatamicCollection::class, Collection::make('lms_courses'), 'course collection');
    $blueprint = mustBe(StatamicBlueprint::class, $collection->entryBlueprint('course'), 'course blueprint');

    // Expect no logo field
    expect($blueprint->hasField('logo'))->toBeFalse();
});

it('embeds an image logo as a data URL, and nothing for a file that is not an image', function (string $file, string $contents, ?string $expected): void {
    // Save a container holding the file, and a template naming it as its logo
    $container = certificateContainer($this->contentDirectory, 'images');
    File::ensureDirectoryExists("{$this->contentDirectory}/images");
    File::put("{$this->contentDirectory}/images/{$file}", $contents);
    $collection = mustBe(StatamicCollection::class, Collection::make(Certificates::COLLECTION), 'certificate collection');
    $collection->save();

    $template = certificateTemplate('template', 'course', ['logo' => $file]);

    // Expect the data URL, or nothing
    expect($container->handle())->toBe('images')
        ->and(CertificateDocument::logo($template))->toBe($expected);
})->with([
    'an image' => ['logo.gif', 'GIF89a-logo', 'data:image/gif;base64,'.base64_encode('GIF89a-logo')],
    'not an image' => ['logo.txt', 'text', null],
    'an empty image' => ['empty.gif', '', null],
]);

it('embeds no logo for a template without one', function (): void {
    // Save a template with no logo
    $collection = mustBe(StatamicCollection::class, Collection::make(Certificates::COLLECTION), 'certificate collection');
    $collection->save();

    // Expect nothing
    expect(CertificateDocument::logo(certificateTemplate('template', 'course')))->toBeNull();
});
