<?php

namespace App\Providers;

use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Tightenco\Ziggy\Ziggy;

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
        Inertia::share([
        'flash' => function () {
            return [
                'success' => session('success'),
                'error'   => session('error'),
            ];
        },
    ]);
        Vite::prefetch(concurrency: 3);

        // Share current route info with Inertia
    


    }
}
