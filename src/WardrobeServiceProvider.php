<?php

namespace ErnestDefoe\Wardrobe;

use Flarum\Foundation\AbstractServiceProvider;
use Flarum\Frontend\Compiler\AssetsRevision;

class WardrobeServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        // Theme builds must not ask every open tab to reload: see the class.
        $this->container->bind(AssetsRevision::class, AssetsRevisionWithoutThemes::class);
    }
}
