<?php

namespace App\Services\Bot;

use App\Models\BotSettings;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\WhatsApp\InteractiveMessage;
use App\Services\WhatsApp\MessageSender;
use App\Services\WhatsApp\OutsideCustomerWindowException;
use App\Services\WhatsApp\WhatsAppException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Decide y envía la respuesta del bot. Orden: urgencias y peticiones de
 * hablar con una persona, menú, palabras clave y, si nada encaja, la IA.
 */
class BotEngine
{
    /** Prefijo de los ids de botones del bot, para distinguirlos de los que envía el CRM. */
    private const MENU_PREFIX = 'bot:menu:';

    private const MEDIA = ['audio', 'image', 'video', 'document', 'location', 'contacts'];

    public function __construct(private MessageSender $sender, private AiResponder $ai) {}

    /** @param  Collection<int, Message>  $pending  mensajes del cliente aún sin atender, del más antiguo al más reciente */
    public function respond(BotSettings $settings, Conversation $conversation, Collection $pending): void
    {
        $last = $pending->last();
        $handoff = fn (string $reason) => $this->handoff($settings, $conversation, $reason, $last->id);

        $texts = $pending->where('type', 'text')->pluck('body')->filter(fn ($t) => trim((string) $t) !== '')->values();

        if ($texts->contains(fn ($t) => TextMatcher::isEmergency($t))) {
            $handoff(Handoff::EMERGENCY);

            return;
        }
        if ($texts->contains(fn ($t) => TextMatcher::isComplaint($t))) {
            $handoff(Handoff::SENSITIVE_TOPIC);

            return;
        }
        if ($texts->contains(fn ($t) => TextMatcher::asksForPerson($t))) {
            $handoff(Handoff::CUSTOMER_REQUEST);

            return;
        }
        if ($pending->contains(fn (Message $m) => in_array($m->type, self::MEDIA, true))) {
            $handoff(Handoff::UNSUPPORTED_MESSAGE); // audios, fotos, informes...: los mira una persona

            return;
        }

        $rule = $this->pressedOption($settings, $pending)
            ?? $this->typedOption($settings, $texts)
            ?? $this->keyword($settings, $texts);

        if ($rule) {
            match ($rule['action']) {
                'reply' => $this->send($settings, $conversation, $last->id, fn () => $this->sender->sendText($conversation, $rule['reply'], 'bot')),
                'menu' => $this->sendMenu($settings, $conversation, $last->id),
                default => $handoff(Handoff::CUSTOMER_REQUEST),
            };

            return;
        }

        // Solo botones que no son del bot (p. ej. "Confirmo" en un recordatorio) o reacciones: es cosa del CRM.
        if ($texts->isEmpty()) {
            return;
        }

        if ($settings->menu && $texts->every(fn ($t) => TextMatcher::isGreeting($t))) {
            $this->sendMenu($settings, $conversation, $last->id);

            return;
        }

        if ($this->ai->isAvailable($settings)) {
            $answer = $this->ai->answer($settings, $conversation, $last->id);

            // Mientras pensaba la IA ha podido contestar una persona: entonces callamos.
            if ($conversation->refresh()->currentMode() === Conversation::HUMAN) {
                return;
            }

            $answer->reply !== null
                ? $this->send($settings, $conversation, $last->id, fn () => $this->sender->sendText($conversation, $answer->reply, 'bot'))
                : $handoff($answer->handoffReason);

            return;
        }

        // Sin IA: se ofrece el menú una vez y, si tampoco sirve, contesta una persona.
        $settings->menu && ! $this->justSentMenu($conversation)
            ? $this->sendMenu($settings, $conversation, $last->id)
            : $handoff(Handoff::AI_UNSURE);
    }

    /** Opción del menú elegida con un botón o en la lista. */
    private function pressedOption(BotSettings $settings, Collection $pending): ?array
    {
        $id = $pending->map(fn (Message $m) => (string) ($m->reply()['id'] ?? ''))
            ->last(fn ($id) => str_starts_with($id, self::MENU_PREFIX));

        if (! $id) {
            return null;
        }

        // Si la opción ya no existe (menú cambiado), se enseña el menú actual o contesta una persona.
        return collect($settings->menu['options'] ?? [])->first(fn ($o) => self::MENU_PREFIX.$o['id'] === $id)
            ?? ['action' => $settings->menu ? 'menu' : 'handoff'];
    }

    /** Opción del menú escrita a mano, por su título. */
    private function typedOption(BotSettings $settings, Collection $texts): ?array
    {
        $written = $texts->map(fn ($t) => TextMatcher::normalize($t))->filter();

        return collect($settings->menu['options'] ?? [])
            ->first(fn ($o) => $written->contains(TextMatcher::normalize($o['title'])));
    }

    private function keyword(BotSettings $settings, Collection $texts): ?array
    {
        return collect($settings->keywords)->first(
            fn ($k) => collect($k['words'])->contains(
                fn ($word) => $texts->contains(fn ($t) => TextMatcher::contains($t, $word))
            )
        );
    }

    private function sendMenu(BotSettings $settings, Conversation $conversation, int $messageId): void
    {
        $menu = $settings->menu;
        $options = collect($menu['options'])->map(fn ($o) => [
            'id' => self::MENU_PREFIX.$o['id'],
            'title' => $o['title'],
            'description' => $o['description'] ?? null,
        ]);

        $fitsInButtons = $options->count() <= InteractiveMessage::MAX_BUTTONS
            && $options->every(fn ($o) => $o['description'] === null && mb_strlen($o['title']) <= InteractiveMessage::BUTTON_TITLE);

        $button = ($menu['button'] ?? null) ?: config('bot.texts.menu_button');
        $interactive = $fitsInButtons
            ? InteractiveMessage::buttons($menu['text'], $options->all())
            : InteractiveMessage::list($menu['text'], $button, [['title' => $button, 'rows' => $options->all()]]);

        $this->send($settings, $conversation, $messageId, fn () => $this->sender->sendInteractive($conversation, $interactive, 'bot'));
    }

    private function justSentMenu(Conversation $conversation): bool
    {
        $last = $conversation->messages()->where('direction', Message::OUT)->latest('id')->first();

        return $last?->sent_by === 'bot' && $last->type === 'interactive';
    }

    public function handoff(BotSettings $settings, Conversation $conversation, string $reason, int $messageId): void
    {
        Handoff::to($settings, $conversation, $reason, $messageId);

        try {
            $this->sender->sendText($conversation, Handoff::message($settings, $reason), 'bot');
        } catch (WhatsAppException|OutsideCustomerWindowException $e) {
            // El CRM ya está avisado y el fallo queda en el mensaje.
            Log::warning('No se pudo avisar al cliente del paso a una persona', ['conversation_id' => $conversation->id]);
        }
    }

    /** Envía; si WhatsApp lo rechaza, avisa al CRM para que conteste una persona. */
    private function send(BotSettings $settings, Conversation $conversation, int $messageId, callable $send): void
    {
        try {
            $send();
        } catch (WhatsAppException|OutsideCustomerWindowException $e) {
            Log::warning('El bot no pudo enviar su respuesta', ['conversation_id' => $conversation->id]);
            Handoff::to($settings, $conversation, Handoff::ERROR, $messageId);
        }
    }
}
