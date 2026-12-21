<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Disabled Vite::prefetch to avoid ~101 KB inline script & 468 background prefetch requests
        // that saturate Apache mpm_prefork (KeepAlive Off) and cloud browser proxies.

        if ($this->app->runningInConsole()) {
            $this->commands([
                \App\Console\Commands\BuildTerminalDataCommand::class,
            ]);
        }
    }
}
