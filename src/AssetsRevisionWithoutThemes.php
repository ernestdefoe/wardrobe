<?php

namespace ErnestDefoe\Wardrobe;

use Flarum\Frontend\Compiler\AssetsRevision;

/**
 * Core's asset revision token, computed without Wardrobe's theme bundles.
 *
 * Core stamps every page with a token hashed from the whole revision manifest
 * and every API response with the current one; when they differ, the forum
 * shows "this site has been updated, reload". Theme bundles are written to
 * that same manifest, and lazily: the first view of a theme after a rebuild
 * builds it, or a queued warm-up does a moment later. So without this, each
 * theme build moved the token for every open tab, whatever theme it showed,
 * and the page that triggered the build had already been stamped with the old
 * token, so it asked for a reload on its first API call. Members on a forum
 * with several themes were asked again and again (Subarist, with Canela).
 *
 * A theme bundle is built only from the shared forum.js and forum.css, so the
 * token still moves whenever a theme's content can: a rebuild of the shared
 * bundles moves their revisions, which stay in the hash.
 *
 * Bound in place of core's class by WardrobeServiceProvider. That core's page
 * payload, its API middleware and flarum/realtime all resolve AssetsRevision
 * from the container is pinned by CoreAssetsContractTest.
 */
class AssetsRevisionWithoutThemes extends AssetsRevision
{
    public function token(): string
    {
        return self::tokenFor(array_filter(
            $this->versioner->allRevisions(),
            fn (string $file) => ! str_starts_with($file, ThemeAssets::PREFIX),
            ARRAY_FILTER_USE_KEY
        ));
    }
}
