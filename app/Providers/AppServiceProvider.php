<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Límite por CRM (no por IP): todos los CRMs pueden salir de la misma IP.
        RateLimiter::for('crm-api', fn (Request $request) => Limit::perMinute(600)->by(
            $request->attributes->get('crm')?->id ?? $request->ip()
        ));
    }
}
