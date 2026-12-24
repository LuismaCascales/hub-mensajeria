<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\ConversationResource;
use App\Http\Resources\MessageResource;
use App\Models\Conversation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ConversationController extends ApiController
{
    public function index(Request $request, string $externalId): AnonymousResourceCollection
    {
        $account = $this->account($request, $externalId);

        $conversations = $account->conversations()
            ->with(['channel', 'contact'])
            ->when($request->boolean('unread'), fn ($q) => $q->where('unread_count', '>', 0))
            ->orderByDesc('last_message_at')
            ->paginate(min((int) $request->query('per_page', 30), 100));

        return ConversationResource::collection($conversations);
    }

    public function show(Request $request, string $externalId, int $conversation): ConversationResource
    {
        return new ConversationResource($this->conversation($this->account($request, $externalId), $conversation));
    }

    /** Mensajes de la conversación, del más reciente al más antiguo. */
    public function messages(Request $request, string $externalId, int $conversation): AnonymousResourceCollection
    {
        $conversation = $this->conversation($this->account($request, $externalId), $conversation);

        return MessageResource::collection(
            $conversation->messages()->orderByDesc('id')->paginate(min((int) $request->query('per_page', 50), 200))
        );
    }

    public function markRead(Request $request, string $externalId, int $conversation): JsonResponse
    {
        $this->conversation($this->account($request, $externalId), $conversation)->update(['unread_count' => 0]);

        return response()->json(['data' => ['unread_count' => 0]]);
    }

    /**
     * Quién lleva la conversación: "human" calla al bot y "bot" se la devuelve.
     * resume_after_hours: horas de silencio (por defecto, las de la cuenta; null = hasta nuevo aviso).
     */
    public function setMode(Request $request, string $externalId, int $conversation): ConversationResource
    {
        $data = $request->validate([
            'mode' => ['required', 'in:bot,human'],
            'resume_after_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
        ]);

        $account = $this->account($request, $externalId);
        $conversation = $this->conversation($account, $conversation);

        if ($data['mode'] === Conversation::BOT) {
            $conversation->resumeBot();
        } else {
            $default = $account->botSettings ? $account->botSettings->resume_after_hours : config('bot.resume_after_hours');
            $conversation->pauseBot(array_key_exists('resume_after_hours', $data) ? $data['resume_after_hours'] : $default);
        }

        return new ConversationResource($conversation);
    }
}
