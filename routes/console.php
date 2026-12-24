<?php

use App\Jobs\RecordQueueHeartbeat;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Tareas programadas. En producción las lanza un único cron de schedule:run
// cada minuto (ver docs/despliegue.md).
Schedule::job(new RecordQueueHeartbeat)->everyMinute()
    ->when(fn () => config('operations.health.check_queue'));
Schedule::command('queue:prune-failed', ['--hours' => 24 * 14])
    ->timezone('Europe/Madrid')->dailyAt('04:10');
Schedule::command('model:prune', ['--model' => WebhookEvent::class])
    ->timezone('Europe/Madrid')->dailyAt('04:20');
