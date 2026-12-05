<?php

namespace MockKit\Laravel;

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Support\ServiceProvider;
use MockKit\Laravel\Console\ExportCommand;
use MockKit\Laravel\Console\InstallCommand;
use MockKit\Laravel\Http\Middleware\UseViewerOrigin;

class MockKitServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/mockkit.php', 'mockkit');
    }

    public function boot()
    {
        $this->registerViewerOriginMiddleware();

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

    /**
     * Adds UseViewerOrigin in front of the global middleware in the local environment, so that pages
     * viewed through `mockkit dev` link back into the viewer.
     */
    private function registerViewerOriginMiddleware()
    {
        if (! $this->app->environment('local') || ! $this->app['config']->get('mockkit.dev.viewer_origin', true)) {
            return;
        }

        $prepend = function ($kernel) {
            if (method_exists($kernel, 'hasMiddleware') && $kernel->hasMiddleware(UseViewerOrigin::class)) {
                return;
            }
            if (method_exists($kernel, 'prependMiddleware')) {
                $kernel->prependMiddleware(UseViewerOrigin::class);
            }
        };

        // In a web request the kernel already exists. Otherwise (Artisan, tests), wait until it is
        // created instead of creating it here.
        if ($this->app->resolved(HttpKernel::class)) {
            $prepend($this->app->make(HttpKernel::class));
        } else {
            $this->app->afterResolving(HttpKernel::class, $prepend);
        }
    }
}
