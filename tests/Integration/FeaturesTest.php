<?php

declare(strict_types=1);

use UAMSWeb\Aether\Lms\Features;

/**
 * Each feature switch in `config/aether-lms.php` is read through the config,
 * defaults to on, and turns off its own feature alone.
 *
 * @command  vendor/bin/pest tests/Integration/FeaturesTest.php
 */
it('loads one switch per feature from the add-on config, each on by default', function (): void {
    // Read the merged feature switches
    $switches = config('aether-lms.features');

    // Expect exactly the documented switches, every one on
    expect($switches)->toBe(array_fill_keys(Features::ALL, true));
});

it('turns off only the feature whose switch the config turns off', function (string $feature): void {
    // Switch the one feature off
    config()->set("aether-lms.features.{$feature}", false);

    // Expect that feature off and every other one still on
    foreach (Features::ALL as $other) {
        expect(Features::enabled($other))->toBe($other !== $feature, $other);
    }
})->with(Features::ALL);

it('counts a switch missing from the config as on', function (): void {
    // Drop every switch, as a host's older published config would
    config()->set('aether-lms.features', []);

    // Expect every feature on
    foreach (Features::ALL as $feature) {
        expect(Features::enabled($feature))->toBeTrue($feature);
    }
});

it('reads 0 as off and 1 as on', function (): void {
    // Set a switch the way an environment string might arrive
    config()->set('aether-lms.features.'.Features::QUIZZES, 0);
    config()->set('aether-lms.features.'.Features::BLOCKS, 1);

    // Expect the values cast to booleans
    expect(Features::enabled(Features::QUIZZES))->toBeFalse()
        ->and(Features::enabled(Features::BLOCKS))->toBeTrue();
});
