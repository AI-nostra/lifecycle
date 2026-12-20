<?php

declare(strict_types=1);

namespace AiNostra\Lifecycle;

use AiNostra\Lifecycle\Console\RebuildCommand;
use Illuminate\Support\ServiceProvider;

final class LifecycleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(LifecycleRegistry::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([RebuildCommand::class]);
        }
    }
}
