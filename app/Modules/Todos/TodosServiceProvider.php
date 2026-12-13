<?php

namespace App\Modules\Todos;

use Illuminate\Support\ServiceProvider;

/**
 * Only registered by ModuleServiceProvider while the `todos` module
 * (config/modules.php) is switched on — its routes exist only then.
 */
class TodosServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/todos.php'));
    }
}
