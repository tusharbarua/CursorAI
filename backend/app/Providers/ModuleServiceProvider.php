<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class ModuleServiceProvider extends ServiceProvider
{
    /** @var array<int, string> */
    protected array $modules = [
        'Core',
        'Accounting',
        'Sales',
        'Inventory',
        'Procurement',
        'Projects',
        'Documents',
        'Solar',
        'HR',
        'Reporting',
        'Notifications',
    ];

    public function register(): void
    {
        foreach ($this->modules as $module) {
            $providerClass = "App\\Modules\\{$module}\\Providers\\{$module}ServiceProvider";
            if (class_exists($providerClass)) {
                $this->app->register($providerClass);
            }
        }
    }

    public function boot(): void
    {
        //
    }
}
