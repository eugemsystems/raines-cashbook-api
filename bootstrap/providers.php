<?php

use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\ModuleServiceProvider;
use App\Providers\SettingsServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    SettingsServiceProvider::class,
    ModuleServiceProvider::class,
];
