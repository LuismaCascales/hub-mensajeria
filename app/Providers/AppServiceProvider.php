<?php

namespace App\Providers;

use Anthropic\Client;
use GuzzleHttp\Client as Guzzle;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Client::class, fn () => new Client(
            apiKey: (string) config('bot.ai.key'),
            requestOptions: [
                'transporter' => new Guzzle(['timeout' => config('bot.ai.timeout'), 'connect_timeout' => 5]),
                'maxRetries' => 1,
            ],
            openTelemetry: false,
        ));
    }

    public function boot(): void
    {
        // Límite por CRM (no por IP): todos los CRMs pueden salir de la misma IP.
        RateLimiter::for('crm-api', fn (Request $request) => Limit::perMinute(600)->by(
            $request->attributes->get('crm')?->id ?? $request->ip()
        ));
    }
}
