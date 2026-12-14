<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\MessageResource;
use App\Services\WhatsApp\MessageSender;
use App\Services\WhatsApp\OutsideCustomerWindowException;
use App\Services\WhatsApp\WhatsAppException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MessageController extends ApiController
{
    /**
     * Envía un WhatsApp: texto libre (solo dentro de las 24 h) o plantilla
     * aprobada (siempre). El destinatario va en formato internacional sin "+".
     */
    public function store(Request $request, string $externalId, MessageSender $sender): JsonResponse
    {
        $data = $request->validate([
            'to' => ['required', 'string', 'regex:/^[1-9]\d{6,14}$/'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'text' => ['required_without:template', 'prohibits:template', 'string', 'max:4096'],
            'template' => ['required_without:text', 'array'],
            'template.name' => ['required_with:template', 'string', 'max:512'],
            'template.language' => ['required_with:template', 'string', 'max:15'],
            'template.components' => ['sometimes', 'array'],
            'reference' => ['nullable', 'string', 'max:100'],
        ], [
            'to.regex' => 'El teléfono debe ir en formato internacional, solo dígitos y sin "+" (p. ej. 34600111222).',
        ]);

        $account = $this->account($request, $externalId);
        $channel = $account->whatsappChannel();
        if (! $channel) {
            return response()->json(['message' => 'La cuenta no tiene un número de WhatsApp conectado.', 'code' => 'no_channel'], 422);
        }

        $conversation = $sender->conversationFor($account, $channel, $data['to'], $data['contact_name'] ?? null);

        try {
            $message = isset($data['text'])
                ? $sender->sendText($conversation, $data['text'], 'api', $data['reference'] ?? null)
                : $sender->sendTemplate(
                    $conversation,
                    $data['template']['name'],
                    $data['template']['language'],
                    $data['template']['components'] ?? [],
                    'api',
                    $data['reference'] ?? null,
                );
        } catch (OutsideCustomerWindowException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => 'outside_customer_window'], 422);
        } catch (WhatsAppException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => 'provider_error', 'error' => $e->error], 502);
        }

        return response()->json(['data' => (new MessageResource($message))->resolve()], 201);
    }
}
