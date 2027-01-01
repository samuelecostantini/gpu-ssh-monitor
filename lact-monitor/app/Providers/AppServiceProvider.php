<?php

namespace App\Providers;

use DateTimeZone;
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
        // Read straight from the environment: the phone's zone can change
        // while the config stays cached.
        $timezone = getenv('DEVICE_TIMEZONE');

        if ($timezone !== false && in_array($timezone, timezone_identifiers_list(DateTimeZone::ALL_WITH_BC), true)) {
            date_default_timezone_set($timezone);
        }
    }
}
