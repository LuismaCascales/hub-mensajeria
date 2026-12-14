<?php

namespace App\Services\WhatsApp;

use App\Models\Channel;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Llamadas a la WhatsApp Cloud API (Graph API de Meta) en nombre de un canal.
 */
class WhatsAppClient
{
    /**
     * Envía un mensaje. $message es la parte específica del tipo, p. ej.
     * ['type' => 'text', 'text' => ['body' => 'Hola']].
     *
     * @return string wamid del mensaje creado
     *
     * @throws WhatsAppException
     */
    public function send(Channel $channel, string $to, array $message): string
    {
        $url = sprintf(
            '%s/%s/%s/messages',
            rtrim(config('services.meta.graph_url'), '/'),
            config('services.meta.graph_version'),
            $channel->provider_id,
        );

        try {
            $response = Http::withToken($channel->access_token)
                ->acceptJson()
                ->timeout(15)
                ->post($url, [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $to,
                    ...$message,
                ]);
        } catch (ConnectionException $e) {
            throw new WhatsAppException('No se pudo conectar con Meta: '.$e->getMessage(), ['code' => 'connection_error']);
        }

        if ($response->failed()) {
            $error = $response->json('error') ?? ['message' => $response->body()];
            throw new WhatsAppException($error['message'] ?? 'Error de Meta', $error, $response->status());
        }

        $id = $response->json('messages.0.id');
        if (! $id) {
            throw new WhatsAppException('Respuesta de Meta sin id de mensaje', ['body' => $response->json()]);
        }

        return $id;
    }
}
