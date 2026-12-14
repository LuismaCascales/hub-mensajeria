<?php

namespace App\Console\Commands;

use App\Models\Channel;
use App\Models\CrmApp;
use Illuminate\Console\Command;

/**
 * Alta manual de un número (fase A: números propios). En la fase B lo hará
 * el Embedded Signup de Meta desde la pantalla de alta de cada clínica.
 */
class ConectarWhatsApp extends Command
{
    protected $signature = 'hub:whatsapp-conectar
        {crm : slug del CRM}
        {cuenta : external_id de la cuenta (clínica) en ese CRM}
        {phone_number_id : Phone number ID de WhatsApp Manager}
        {--waba= : WhatsApp Business Account ID}
        {--telefono= : Número visible, p. ej. +34 600 111 222}
        {--nombre= : Nombre visible}';

    protected $description = 'Conecta (o actualiza) un número de WhatsApp a una cuenta; pide el token de acceso sin mostrarlo';

    public function handle(): int
    {
        $crm = CrmApp::where('slug', $this->argument('crm'))->first();
        if (! $crm) {
            $this->error('No existe ese CRM.');

            return self::FAILURE;
        }

        $account = $crm->accounts()->where('external_id', $this->argument('cuenta'))->first();
        if (! $account) {
            $this->error('Esa cuenta no existe todavía: el CRM debe darla de alta antes (PUT /api/v1/accounts/{id}).');

            return self::FAILURE;
        }

        $existing = Channel::where('type', Channel::WHATSAPP)->where('provider_id', $this->argument('phone_number_id'))->first();
        if ($existing && $existing->account_id !== $account->id) {
            $this->error('Ese número ya está conectado a otra cuenta.');

            return self::FAILURE;
        }

        $token = (string) $this->secret('Token de acceso (usuario del sistema de Meta)');
        if ($token === '') {
            $this->error('El token es obligatorio.');

            return self::FAILURE;
        }

        $channel = Channel::updateOrCreate(
            ['type' => Channel::WHATSAPP, 'provider_id' => $this->argument('phone_number_id')],
            array_filter([
                'account_id' => $account->id,
                'waba_id' => $this->option('waba'),
                'display_phone' => $this->option('telefono'),
                'display_name' => $this->option('nombre'),
                'access_token' => $token,
                'onboarding' => 'manual',
                'is_active' => true,
            ], fn ($v) => $v !== null),
        );

        $this->info("Número conectado a «{$account->name}» (canal #{$channel->id}).");

        return self::SUCCESS;
    }
}
