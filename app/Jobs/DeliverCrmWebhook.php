<?php

namespace App\Jobs;

use App\Models\Account;
use App\Support\CrmWebhookSignature;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Avisa a un CRM de algo que ha pasado en una de sus cuentas (mensaje
 * recibido, cambio de estado...). Reintenta si el CRM no responde 2xx.
 *
 * Va cifrado en la cola (Redis y failed_jobs) porque lleva el texto del mensaje.
 */
class DeliverCrmWebhook implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    public string $eventId;

    public function __construct(public int $accountId, public string $event, public array $data)
    {
        $this->eventId = (string) Str::uuid();
    }

    public static function for(Account $account, string $event, array $data): void
    {
        if ($account->crmApp?->webhook_url) {
            self::dispatch($account->id, $event, $data);
        }
    }

    public function backoff(): array
    {
        return [10, 60, 300, 900, 3600];
    }

    public function handle(): void
    {
        $account = Account::with('crmApp')->find($this->accountId);
        $crm = $account?->crmApp;
        if (! $crm?->webhook_url || ! $crm->is_active) {
            return;
        }

        $body = json_encode([
            'id' => $this->eventId,
            'event' => $this->event,
            'account_external_id' => $account->external_id,
            'created_at' => now()->toIso8601String(),
            'data' => $this->data,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $response = Http::timeout(10)
            ->withHeaders([
                CrmWebhookSignature::HEADER => CrmWebhookSignature::sign($body, $crm->webhook_secret),
                'X-Hub-Event' => $this->event,
                'X-Hub-Delivery' => $this->eventId,
            ])
            ->withBody($body, 'application/json')
            ->post($crm->webhook_url);

        if (! $response->successful()) {
            throw new RuntimeException("El CRM {$crm->slug} respondió {$response->status()} al aviso {$this->event}");
        }
    }
}
