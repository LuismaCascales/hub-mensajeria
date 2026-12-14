<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\ConversationResource;
use App\Http\Resources\MessageResource;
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
}
