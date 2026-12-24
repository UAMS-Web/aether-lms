<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Statamic\Facades\Collection;
use UAMSWeb\Aether\Lms\Certificates\Certificates;
use UAMSWeb\Aether\Lms\Features;
use UAMSWeb\Aether\Lms\Quizzes\Quizzes;
use UAMSWeb\Aether\Lms\Structure\Structure;

/**
 * Creates the course, lesson, topic, quiz and certificate collections in the host's content.
 *
 * The course, lesson and topic collections it creates use the add-on's own
 * templates (`aether-lms::course`, `aether-lms::lesson`, `aether-lms::topic`).
 * A collection that already exists is left as it is, so the command can be run
 * again after an upgrade.
 */
#[Description('Create the course, lesson, topic, quiz and certificate collections that are missing')]
#[Signature('aether-lms:install-collections')]
final class InstallCollections extends Command
{
    /**
     * Create each missing collection and report what was done.
     *
     * @return int The exit status: 0 on success, 1 when the structure feature is off.
     */
    public function handle(): int
    {
        // Refuse when the structure feature is switched off
        if (! Features::enabled(Features::STRUCTURE)) {
            $this->error('The structure feature is off (aether-lms.features.structure), so no collection was created.');

            return self::FAILURE;
        }

        // Create each collection that does not exist yet, the quizzes and certificates only while their feature is on
        $collections = Structure::COLLECTIONS
            + (Quizzes::enabled() ? [Quizzes::COLLECTION => Quizzes::TITLE] : [])
            + (Certificates::enabled() ? [Certificates::COLLECTION => Certificates::TITLE] : []);
        foreach ($collections as $handle => $title) {
            if (Collection::findByHandle($handle) !== null) {
                $this->line("Exists: {$handle}");

                continue;
            }

            $collection = Collection::make($handle);
            $collection->title($title);
            if (isset(Structure::TEMPLATES[$handle])) {
                $collection->template(Structure::TEMPLATES[$handle]);
            }

            $collection->save();
            $this->info("Created: {$handle}");
        }

        return self::SUCCESS;
    }
}
