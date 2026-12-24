<?php

namespace App\Services\Bot;

use App\Jobs\DeliverCrmWebhook;
use App\Models\BotSettings;
use App\Models\Conversation;

/** Paso de la conversación a una persona, con aviso al CRM. */
class Handoff
{
    public const CUSTOMER_REQUEST = 'customer_request';

    public const AI_UNSURE = 'ai_unsure';

    public const SENSITIVE_TOPIC = 'sensitive_topic';

    public const EMERGENCY = 'emergency';

    public const UNSUPPORTED_MESSAGE = 'unsupported_message';

    public const ERROR = 'error';

    public static function to(BotSettings $settings, Conversation $conversation, string $reason, int $messageId): void
    {
        $conversation->pauseBot($settings->resume_after_hours);

        DeliverCrmWebhook::for($settings->account, 'conversation.handoff', [
            'conversation_id' => $conversation->id,
            'contact' => ['id' => $conversation->contact->external_id, 'name' => $conversation->contact->name],
            'reason' => $reason,
            'message_id' => $messageId,
            'bot_resumes_at' => $conversation->bot_resumes_at?->toIso8601String(),
        ]);
    }

    /** Texto para el cliente al pasarle con una persona. */
    public static function message(BotSettings $settings, string $reason): string
    {
        return match (true) {
            $reason === self::EMERGENCY => config('bot.texts.emergency'),
            $settings->handoff_message !== null => $settings->handoff_message,
            $settings->isOpen() === false => config('bot.texts.handoff_closed'),
            default => config('bot.texts.handoff'),
        };
    }
}
