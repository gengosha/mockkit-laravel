<?php

namespace MockKit\Laravel;

use Illuminate\Support\ServiceProvider;
use MockKit\Laravel\Console\ExportCommand;
use MockKit\Laravel\Console\InstallCommand;

class MockKitServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/mockkit.php', 'mockkit');
    }

    public function boot()
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__ . '/../config/mockkit.php' => $this->app->configPath('mockkit.php'),
        ], 'mockkit-config');

        $this->commands([
            InstallCommand::class,
            ExportCommand::class,
        ]);
    }
}
