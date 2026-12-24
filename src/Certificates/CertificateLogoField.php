<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Lms\Certificates;

use Statamic\Contracts\Assets\AssetContainer;
use Statamic\Events\EntryBlueprintFound;
use Statamic\Facades\AssetContainer as AssetContainers;
use Statamic\Fields\Blueprint;

/**
 * Adds the optional logo field to the certificate blueprint when the site has a container to pick it from.
 *
 * An assets field must name its container when a site has more than one, and
 * the add-on cannot know a site's containers, so the field is not in the
 * blueprint's YAML. It is added here with `aether-lms.certificates.logo_container`,
 * or the site's only container when that is not set; with neither, the
 * blueprint has no logo field.
 */
final class CertificateLogoField
{
    /**
     * Add the logo field to a certificate template's blueprint.
     *
     * @param  EntryBlueprintFound  $event  A blueprint found for an entry.
     */
    public function handle(EntryBlueprintFound $event): void
    {
        $blueprint = $event->blueprint;
        if (! $blueprint instanceof Blueprint || $blueprint->namespace() !== 'collections.'.Certificates::COLLECTION) {
            return;
        }

        $container = self::container();
        if (! $container instanceof AssetContainer) {
            return;
        }

        $blueprint->ensureField('logo', [
            'type' => 'assets',
            'display' => 'Logo',
            'instructions' => 'Optional. An image shown above the heading.',
            'container' => $container->handle(),
            'max_files' => 1,
            'restrict' => false,
            'validate' => ['image'],
        ]);
    }

    /**
     * The container a logo is picked from: the configured one, or the site's only container.
     *
     * @return ?AssetContainer The container, or null when none is configured and the site has none or several.
     */
    public static function container(): ?AssetContainer
    {
        $handle = config('aether-lms.certificates.logo_container');
        if (is_string($handle) && $handle !== '') {
            $container = AssetContainers::find($handle);

            return $container instanceof AssetContainer ? $container : null;
        }

        $containers = AssetContainers::all();
        $only = $containers->count() === 1 ? $containers->first() : null;

        return $only instanceof AssetContainer ? $only : null;
    }
}
