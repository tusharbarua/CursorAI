<?php

namespace App\Providers;

use App\Observers\AuditableObserver;
use App\Repositories\Contracts\OrganizationRepositoryInterface;
use App\Repositories\Contracts\ProjectRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Repositories\Eloquent\OrganizationRepository;
use App\Repositories\Eloquent\ProjectRepository;
use App\Repositories\Eloquent\UserRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OrganizationRepositoryInterface::class, OrganizationRepository::class);
        $this->app->bind(UserRepositoryInterface::class, UserRepository::class);
        $this->app->bind(ProjectRepositoryInterface::class, ProjectRepository::class);
    }

    public function boot(): void
    {
        // Data-loss guard: destructive database commands are allowed only in
        // explicitly disposable local/testing environments.
        DB::prohibitDestructiveCommands(! $this->app->environment(['local', 'testing']));

        $observer = app(AuditableObserver::class);

        foreach (config('audit.models', []) as $modelClass) {
            $modelClass::observe($observer);
        }

        if (config('security.automated_backups_enabled')) {
            Schedule::command('backup:database')->dailyAt('02:00')->withoutOverlapping();
            Schedule::command('backup:documents')->dailyAt('03:00')->withoutOverlapping();
        }
    }
}
