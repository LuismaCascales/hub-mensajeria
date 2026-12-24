<?php

namespace App\Services\WhatsApp;

use App\Models\Account;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;

/**
 * Envía mensajes salientes de WhatsApp y los registra en la conversación.
 */
class MessageSender
{
    public function __construct(private WhatsAppClient $client) {}

    public function conversationFor(Account $account, Channel $channel, string $to, ?string $name = null): Conversation
    {
        $contact = Contact::firstOrCreate(
            ['account_id' => $account->id, 'channel_type' => $channel->type, 'external_id' => $to],
            ['name' => $name],
        );

        return Conversation::firstOrCreate(
            ['channel_id' => $channel->id, 'contact_id' => $contact->id],
            ['account_id' => $account->id],
        );
    }

    /** @throws OutsideCustomerWindowException|WhatsAppException */
    public function sendText(Conversation $conversation, string $text, string $sentBy, ?string $reference = null): Message
    {
        $this->assertWindowOpen($conversation);

        return $this->dispatch($conversation, 'text', $text, [
            'type' => 'text',
            'text' => ['body' => $text, 'preview_url' => false],
        ], $sentBy, $reference);
    }

    /**
     * Texto con botones o con una lista de opciones (ver InteractiveMessage).
     *
     * @throws OutsideCustomerWindowException|WhatsAppException
     */
    public function sendInteractive(Conversation $conversation, array $interactive, string $sentBy, ?string $reference = null): Message
    {
        $this->assertWindowOpen($conversation);

        return $this->dispatch($conversation, 'interactive', $interactive['body']['text'], [
            'type' => 'interactive',
            'interactive' => $interactive,
        ], $sentBy, $reference);
    }

    /**
     * @param  array  $components  componentes de la plantilla tal y como los pide Meta
     *
     * @throws WhatsAppException
     */
    public function sendTemplate(
        Conversation $conversation,
        string $name,
        string $language,
        array $components,
        string $sentBy,
        ?string $reference = null,
    ): Message {
        $template = ['name' => $name, 'language' => ['code' => $language]];
        if ($components !== []) {
            $template['components'] = $components;
        }

        return $this->dispatch($conversation, 'template', null, [
            'type' => 'template',
            'template' => $template,
        ], $sentBy, $reference);
    }

    private function assertWindowOpen(Conversation $conversation): void
    {
        if (! $conversation->isCustomerWindowOpen()) {
            throw new OutsideCustomerWindowException(
                'Han pasado más de 24 h desde el último mensaje del cliente: solo se pueden enviar plantillas aprobadas.'
            );
        }
    }

    private function dispatch(Conversation $conversation, string $type, ?string $body, array $payload, string $sentBy, ?string $reference): Message
    {
        $message = $conversation->messages()->create([
            'direction' => Message::OUT,
            'type' => $type,
            'body' => $body,
            'payload' => $payload,
            'status' => 'queued',
            'sent_by' => $sentBy,
            'reference' => $reference,
        ]);

        try {
            $wamid = $this->client->send($conversation->channel, $conversation->contact->external_id, $payload);
        } catch (WhatsAppException $e) {
            $message->update(['status' => 'failed', 'error' => $e->error ?: ['message' => $e->getMessage()]]);
            throw $e;
        }

        $message->update(['provider_message_id' => $wamid, 'status' => 'sent']);
        $conversation->update(['last_message_at' => now()]);

        return $message;
    }
}
