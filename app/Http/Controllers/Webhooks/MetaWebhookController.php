<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessMetaWebhook;
use App\Models\WebhookEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Único punto de entrada de Meta (WhatsApp e Instagram) para todos los CRMs.
 */
class MetaWebhookController extends Controller
{
    /** Verificación que hace Meta al configurar la URL del webhook. */
    public function verify(Request $request): Response
    {
        $token = config('services.meta.webhook_verify_token');

        if ($request->query('hub_mode') === 'subscribe'
            && is_string($token) && $token !== ''
            && hash_equals($token, (string) $request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200)->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }

    public function receive(Request $request): Response
    {
        $secret = config('services.meta.app_secret');
        $body = $request->getContent();
        $signature = (string) $request->header('X-Hub-Signature-256');

        if (! is_string($secret) || $secret === ''
            || ! hash_equals('sha256='.hash_hmac('sha256', $body, $secret), $signature)) {
            return response('Invalid signature', 403);
        }

        $payload = json_decode($body, true);
        if (! is_array($payload)) {
            return response('Invalid payload', 400);
        }

        // Guardar y responder ya: Meta reintenta si tardamos en contestar.
        $event = WebhookEvent::create(['source' => 'meta', 'payload' => $payload]);
        ProcessMetaWebhook::dispatch($event->id);

        return response('OK', 200);
    }
}
