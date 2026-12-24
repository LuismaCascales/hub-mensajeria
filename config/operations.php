<?php

// Ajustes de funcionamiento en producción. Ver docs/despliegue.md.
return [

    'health' => [
        // Si es true, /up también falla cuando el programador de tareas o los
        // workers de cola llevan demasiado tiempo parados. En local, false.
        'check_queue' => (bool) env('HEALTH_CHECK_QUEUE', false),

        // Minutos sin señal de la cola antes de darla por parada.
        'queue_max_silence_minutes' => (int) env('HEALTH_QUEUE_MAX_SILENCE_MINUTES', 5),
    ],

    // Días que se guarda la copia cruda de los webhooks ya procesados
    // (contienen datos de salud). 0 = no borrar nunca. Los mensajes de la
    // bandeja no se tocan.
    'webhook_events_retention_days' => (int) env('WEBHOOK_EVENTS_RETENTION_DAYS', 0),

];
