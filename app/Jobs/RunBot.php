<?php

namespace App\Jobs;

use App\Models\Account;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Bot\BotEngine;
use App\Services\Bot\Handoff;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

/**
 * Contesta a los últimos mensajes de un cliente. Espera unos segundos para
 * atender juntos los mensajes seguidos: solo actúa el job del último.
 */
class RunBot implements ShouldQueue
{
    use Queueable;

    // Sin reintentos tras un error (podría contestar dos veces): se avisa a una persona.
    public int $tries = 0;

    public int $maxExceptions = 1;

    public int $timeout = 75; // menor que retry_after de la cola

    public bool $failOnTimeout = true;

    public function __construct(public int $conversationId, public int $messageId) {}

    public static function for(Account $account, Message $message): void
    {
        if ($account->is_active && $account->botSettings?->is_enabled) {
            self::dispatch($message->conversation_id, $message->id)->delay(config('bot.reply_delay'));
        }
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(config('bot.max_delay_minutes'));
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping("bot-{$this->conversationId}"))->releaseAfter(5)->expireAfter(90)];
    }

    public function handle(BotEngine $engine): void
    {
        $conversation = Conversation::with(['account.botSettings', 'channel', 'contact'])->find($this->conversationId);
        $settings = $conversation?->account->botSettings;
        if (! $settings || $this->messageId <= $conversation->bot_last_message_id) {
            return;
        }

        $inbound = $conversation->messages()->where('direction', Message::IN);
        if ((clone $inbound)->where('id', '>', $this->messageId)->exists()) {
            return; // el cliente sigue escribiendo: lo atiende el job de su último mensaje
        }

        $trigger = Message::findOrFail($this->messageId);
        $pending = $inbound
            ->where('id', '>', $conversation->bot_last_message_id)
            ->where('created_at', '>=', $trigger->created_at->copy()->subMinutes(10))
            ->orderBy('id')
            ->get();

        // Se marcan como atendidos también si el bot calla, para no contestarlos más tarde.
        $conversation->update(['bot_last_message_id' => $this->messageId]);

        if ($conversation->currentMode() === Conversation::HUMAN
            || ! $conversation->account->is_active
            || ! $conversation->channel->is_active
            || ! $settings->setRelation('account', $conversation->account)->isActiveNow()) {
            return;
        }
        if ($conversation->mode === Conversation::HUMAN) {
            $conversation->resumeBot();
        }

        $engine->respond($settings, $conversation, $pending);
    }

    /** Error inesperado o cola parada demasiado tiempo: que conteste una persona. */
    public function failed(?Throwable $e): void
    {
        $conversation = Conversation::with(['account.botSettings', 'contact'])->find($this->conversationId);
        $settings = $conversation?->account->botSettings;

        if (! $settings
            || $this->messageId < $conversation->bot_last_message_id // ya se atendió un mensaje posterior
            || $conversation->currentMode() === Conversation::HUMAN
            || ! $settings->setRelation('account', $conversation->account)->isActiveNow()) {
            return;
        }

        Handoff::to($settings, $conversation, Handoff::ERROR, $this->messageId);
    }
}
