<?php

namespace App\Listeners;

use App\Jobs\RecordQueueHeartbeat;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Amplía /up: además de que PHP responda, comprueba base de datos, caché
 * (Redis en producción) y que la cola avance. Si algo falla, /up da 500.
 */
class CheckHealth
{
    public function handle(DiagnosingHealth $event): void
    {
        // Mensajes propios: el original puede llevar host o usuario.
        $this->check('Sin conexión con la base de datos', fn () => DB::select('select 1'));
        $heartbeat = $this->check('Sin conexión con la caché', fn () => Cache::get(RecordQueueHeartbeat::CACHE_KEY));

        if (! config('operations.health.check_queue')) {
            return;
        }

        $oldest = now()->subMinutes(config('operations.health.queue_max_silence_minutes'))->timestamp;
        if ((int) $heartbeat < $oldest) {
            throw new RuntimeException('La cola no avanza: revisa los workers y el cron de schedule:run');
        }
    }

    private function check(string $message, callable $probe): mixed
    {
        try {
            return $probe();
        } catch (Throwable $e) {
            throw new RuntimeException($message, previous: $e);
        }
    }
}
