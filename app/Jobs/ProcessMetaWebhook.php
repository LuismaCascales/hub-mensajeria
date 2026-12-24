<?php

namespace App\Jobs;

use App\Http\Resources\MessageResource;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WebhookEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Procesa un webhook de Meta ya guardado: reparte cada mensaje o cambio de
 * estado a la cuenta (clínica) dueña del número y avisa a su CRM.
 */
class ProcessMetaWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $webhookEventId) {}

    public function handle(): void
    {
        $event = WebhookEvent::find($this->webhookEventId);
        if (! $event || $event->processed_at) {
            return;
        }

        try {
            $payload = $event->payload;
            if (($payload['object'] ?? null) === 'whatsapp_business_account') {
                foreach ($payload['entry'] ?? [] as $entry) {
                    foreach ($entry['changes'] ?? [] as $change) {
                        if (($change['field'] ?? null) === 'messages') {
                            $this->handleWhatsAppValue($change['value'] ?? []);
                        }
                    }
                }
            }
            // Instagram ("object": "instagram") llegará en la fase de Instagram.

            $event->update(['processed_at' => now(), 'error' => null]);
        } catch (Throwable $e) {
            $event->update(['error' => $e->getMessage()]);
            throw $e;
        }
    }

    private function handleWhatsAppValue(array $value): void
    {
        $phoneNumberId = $value['metadata']['phone_number_id'] ?? null;
        $channel = $phoneNumberId
            ? Channel::with('account.crmApp')->where('type', Channel::WHATSAPP)->where('provider_id', $phoneNumberId)->first()
            : null;

        if (! $channel) {
            Log::warning('Webhook de WhatsApp para un número no registrado en el hub', ['phone_number_id' => $phoneNumberId]);

            return;
        }

        $names = collect($value['contacts'] ?? [])->mapWithKeys(
            fn ($c) => [$c['wa_id'] ?? '' => $c['profile']['name'] ?? null]
        );

        foreach ($value['messages'] ?? [] as $raw) {
            $this->storeInbound($channel, $raw, $names[$raw['from'] ?? ''] ?? null);
        }

        foreach ($value['statuses'] ?? [] as $status) {
            $this->applyStatus($channel, $status);
        }
    }

    private function storeInbound(Channel $channel, array $raw, ?string $name): void
    {
        $wamid = $raw['id'] ?? null;
        $from = $raw['from'] ?? null;
        if (! $wamid || ! $from || Message::where('provider_message_id', $wamid)->exists()) {
            return; // Meta puede repetir webhooks: ignoramos duplicados.
        }

        $account = $channel->account;
        $at = isset($raw['timestamp']) ? Carbon::createFromTimestamp((int) $raw['timestamp']) : now();

        [$conversation, $message] = DB::transaction(function () use ($channel, $account, $raw, $name, $from, $wamid, $at) {
            $contact = Contact::firstOrCreate(
                ['account_id' => $account->id, 'channel_type' => Channel::WHATSAPP, 'external_id' => $from],
                ['name' => $name],
            );
            if ($name && $contact->name !== $name) {
                $contact->update(['name' => $name]);
            }

            $conversation = Conversation::firstOrCreate(
                ['channel_id' => $channel->id, 'contact_id' => $contact->id],
                ['account_id' => $account->id],
            );

            $message = $conversation->messages()->create([
                'direction' => Message::IN,
                'type' => $raw['type'] ?? 'unknown',
                'body' => self::extractText($raw),
                'payload' => $raw,
                'provider_message_id' => $wamid,
                'status' => 'received',
            ]);

            $conversation->forceFill([
                'last_inbound_at' => $at,
                'last_message_at' => $at,
                'unread_count' => $conversation->unread_count + 1,
            ])->save();

            return [$conversation, $message];
        });

        $conversation->load('contact');
        DeliverCrmWebhook::for($account, 'message.received', [
            'conversation_id' => $conversation->id,
            'contact' => ['id' => $from, 'name' => $conversation->contact->name],
            'message' => (new MessageResource($message))->resolve(),
        ]);

        RunBot::for($account, $message);
    }

    private function applyStatus(Channel $channel, array $status): void
    {
        $message = Message::where('provider_message_id', $status['id'] ?? '')
            ->whereHas('conversation', fn ($q) => $q->where('channel_id', $channel->id))
            ->first();

        if (! $message || ! $message->applyStatus($status['status'] ?? '', $status['errors'][0] ?? null)) {
            return;
        }

        DeliverCrmWebhook::for($channel->account, 'message.status', [
            'conversation_id' => $message->conversation_id,
            'message_id' => $message->id,
            'reference' => $message->reference,
            'status' => $message->status,
            'error' => $message->error,
        ]);
    }

    /** Texto legible de cualquier tipo de mensaje entrante (para bandeja, bot y CRM). */
    public static function extractText(array $raw): ?string
    {
        return match ($raw['type'] ?? null) {
            'text' => $raw['text']['body'] ?? null,
            'button' => $raw['button']['text'] ?? null,
            'interactive' => $raw['interactive']['button_reply']['title']
                ?? $raw['interactive']['list_reply']['title'] ?? null,
            'image', 'video', 'document' => $raw[$raw['type']]['caption'] ?? null,
            'reaction' => $raw['reaction']['emoji'] ?? null,
            'location' => trim(($raw['location']['name'] ?? '').' '.($raw['location']['address'] ?? '')) ?: null,
            default => null,
        };
    }
}
