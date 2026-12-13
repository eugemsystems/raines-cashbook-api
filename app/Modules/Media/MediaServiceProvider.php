<?php

namespace App\Modules\Media;

use Illuminate\Support\ServiceProvider;

/**
 * Only registered by ModuleServiceProvider while the `media` module
 * (config/modules.php) is switched on — its upload endpoint, admin library
 * and settings exist only then. Other modules that optionally attach files
 * (see App\Models\Attachment) must feature-detect this module before
 * showing an upload control, per the kit's module contract.
 */
class MediaServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/media.php'));
    }
}
