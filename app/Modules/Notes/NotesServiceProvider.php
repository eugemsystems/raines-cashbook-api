<?php

namespace App\Modules\Notes;

use Illuminate\Support\ServiceProvider;

/**
 * Only registered by ModuleServiceProvider while the `notes` module
 * (config/modules.php) is switched on — its routes exist only then.
 */
class NotesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/notes.php'));
    }
}
