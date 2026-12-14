<?php

namespace Tests\Feature\Concerns;

use App\Models\Account;
use App\Models\Channel;
use App\Models\CrmApp;

trait CreatesHubData
{
    protected CrmApp $crm;

    protected string $token;

    protected Account $account;

    protected Channel $channel;

    protected function setUpHub(?string $webhookUrl = 'https://crm.test/hub/webhook'): void
    {
        [$this->crm, $this->token] = CrmApp::register('FisioCRM', $webhookUrl);

        $this->account = $this->crm->accounts()->create(['external_id' => 'clinica-1', 'name' => 'Clínica Pérez']);

        $this->channel = $this->account->channels()->create([
            'type' => Channel::WHATSAPP,
            'provider_id' => '1111',
            'waba_id' => '9999',
            'access_token' => 'meta-token',
        ]);
    }

    protected function api(): static
    {
        return $this->withToken($this->token)->withHeader('Accept', 'application/json');
    }

    /** Envía un webhook de Meta firmado como lo haría Meta. */
    protected function postMetaWebhook(array $payload, ?string $secret = 'test-app-secret')
    {
        $body = json_encode($payload);

        return $this->call('POST', '/api/webhooks/meta', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, (string) $secret),
        ], $body);
    }

    protected function whatsappPayload(array $value): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => '9999',
                'changes' => [[
                    'field' => 'messages',
                    'value' => ['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => '1111'], ...$value],
                ]],
            ]],
        ];
    }

    protected function inboundText(string $wamid, string $text, string $from = '34600111222', ?int $timestamp = null): array
    {
        return $this->whatsappPayload([
            'contacts' => [['wa_id' => $from, 'profile' => ['name' => 'Ana López']]],
            'messages' => [[
                'from' => $from,
                'id' => $wamid,
                'timestamp' => (string) ($timestamp ?? now()->timestamp),
                'type' => 'text',
                'text' => ['body' => $text],
            ]],
        ]);
    }
}
