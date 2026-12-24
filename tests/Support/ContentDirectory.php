<?php

declare(strict_types=1);

use Statamic\Facades\Stache;
use Statamic\Stache\Stores\Store;

if (! function_exists('isolateContent')) {
    /**
     * Point the collection, entry and asset container stores at a directory of
     * this test's own, so no parallel worker writes into another's content or into
     * the repository.
     *
     * @return string The directory, which the test deletes when it is done.
     */
    function isolateContent(): string
    {
        // Make a directory name no other test or worker uses
        $directory = storage_path('framework/testing/aether-lms-'.uniqid('', true));

        // Point each store the tests write at it
        $stores = ['collections' => 'collections', 'entries' => 'collections', 'asset-containers' => 'assets'];
        foreach ($stores as $store => $subdirectory) {
            mustBe(Store::class, Stache::store($store), "the {$store} store")->directory("{$directory}/{$subdirectory}");
        }

        return $directory;
    }
}
