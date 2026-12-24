<?php

namespace App\Console\Commands;

use App\Models\Channel;
use App\Models\Contact;
use App\Models\CrmApp;
use App\Models\Message;
use App\Models\WebhookEvent;
use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Revisión completa tras instalar, desplegar o restaurar una copia. No
 * muestra secretos ni contenido de mensajes.
 */
class ComprobarHub extends Command
{
    /** Columnas cifradas con APP_KEY. */
    private const ENCRYPTED = [
        CrmApp::class => ['webhook_secret'],
        Channel::class => ['access_token'],
        Contact::class => ['name'],
        Message::class => ['body', 'payload', 'error'],
        WebhookEvent::class => ['payload'],
    ];

    protected $signature = 'hub:comprobar
        {--muestra=200 : Filas más antiguas y más recientes que se descifran de cada tabla}';

    protected $description = 'Comprueba la configuración de producción, los servicios y que APP_KEY descifra los datos';

    private bool $ok = true;

    public function handle(): int
    {
        $this->line('Configuración');
        $this->report('APP_ENV es production', app()->isProduction());
        $this->report('APP_DEBUG está desactivado', ! config('app.debug'));
        $this->report('APP_KEY está definida', (string) config('app.key') !== '');
        $this->report('APP_URL usa https', str_starts_with((string) config('app.url'), 'https://'));
        $this->report('La cola usa Redis', config('queue.default') === 'redis');
        $this->report('La caché usa Redis', config('cache.default') === 'redis');
        $this->report('META_APP_SECRET está definido', (string) config('services.meta.app_secret') !== '');
        $this->report('META_WEBHOOK_VERIFY_TOKEN está definido', (string) config('services.meta.webhook_verify_token') !== '');

        $this->newLine();
        $this->line('Servicios (lo mismo que mira /up)');
        try {
            Event::dispatch(new DiagnosingHealth);
            $this->report('Base de datos, caché y cola responden', true);
        } catch (Throwable $e) {
            $this->report($e->getMessage(), false);
        }

        $this->newLine();
        $this->line('Datos cifrados');
        foreach (self::ENCRYPTED as $model => $columns) {
            $this->checkEncryption($model, $columns);
        }

        $this->newLine();
        if (! $this->ok) {
            $this->error('Hay puntos por corregir (marcados con ✗). Ver docs/despliegue.md.');

            return self::FAILURE;
        }
        $this->info('Todo correcto.');

        return self::SUCCESS;
    }

    private function checkEncryption(string $model, array $columns): void
    {
        $table = (new $model)->getTable();

        try {
            if (! Schema::hasTable($table)) {
                $this->report("{$table}: falta la tabla (¿migraciones?)", false);

                return;
            }

            // Antiguas y recientes: una APP_KEY cambiada solo falla en una de las dos.
            $limit = max(1, (int) $this->option('muestra'));
            $rows = $model::query()->oldest('id')->limit($limit)->get()
                ->merge($model::query()->latest('id')->limit($limit)->get());
        } catch (Throwable) {
            $this->report("{$table}: no se puede leer", false);

            return;
        }

        $failed = $rows->filter(function ($row) use ($columns) {
            try {
                foreach ($columns as $column) {
                    $row->getAttribute($column);
                }

                return false;
            } catch (DecryptException) {
                return true;
            }
        })->count();

        $this->report(
            $failed === 0
                ? "{$table}: {$rows->count()} filas revisadas"
                : "{$table}: {$failed} de {$rows->count()} filas no se descifran con esta APP_KEY",
            $failed === 0,
        );
    }

    private function report(string $text, bool $ok): void
    {
        $this->ok = $this->ok && $ok;
        $this->line($ok ? "  <info>✓</info> {$text}" : "  <error>✗</error> {$text}");
    }
}
