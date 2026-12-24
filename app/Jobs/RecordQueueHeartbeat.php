<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * Señal de vida: el programador la encola cada minuto y un worker la anota.
 * Si deja de anotarse, falla el programador o la cola (ver CheckHealth).
 */
class RecordQueueHeartbeat implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const CACHE_KEY = 'health:queue-heartbeat';

    /** Con la cola parada, evita acumular una señal por minuto. */
    public int $uniqueFor = 120;

    public function handle(): void
    {
        Cache::forever(self::CACHE_KEY, now()->timestamp);
    }
}
