<?php

namespace App\Http\Resources;

use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Conversation */
class ConversationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'channel' => $this->channel->type,
            'contact' => [
                'id' => $this->contact->external_id,
                'name' => $this->contact->name,
            ],
            'mode' => $this->mode,
            'unread_count' => $this->unread_count,
            'last_inbound_at' => $this->last_inbound_at?->toIso8601String(),
            'last_message_at' => $this->last_message_at?->toIso8601String(),
            'customer_window_open' => $this->isCustomerWindowOpen(),
            'customer_window_expires_at' => $this->customerWindowExpiresAt()?->toIso8601String(),
        ];
    }
}
