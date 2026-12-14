<?php

namespace App\Console\Commands;

use App\Models\CrmApp;
use Illuminate\Console\Command;

class CrearCrm extends Command
{
    protected $signature = 'hub:crm-crear {nombre : Nombre del CRM, p. ej. FisioCRM} {--webhook-url= : URL del CRM que recibirá los avisos}';

    protected $description = 'Da de alta un CRM y muestra su token de API y su secreto de webhooks (solo una vez)';

    public function handle(): int
    {
        [$crm, $token] = CrmApp::register($this->argument('nombre'), $this->option('webhook-url'));

        $this->info("CRM «{$crm->name}» creado (slug: {$crm->slug}).");
        $this->newLine();
        $this->line('Guarda estos valores en el .env del CRM. El token NO se puede volver a ver:');
        $this->line("  HUB_API_TOKEN={$token}");
        $this->line("  HUB_WEBHOOK_SECRET={$crm->webhook_secret}");

        return self::SUCCESS;
    }
}
