<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Conversation extends Model
{
    /** Horas que Meta deja responder libremente tras el último mensaje del cliente. */
    public const CUSTOMER_WINDOW_HOURS = 24;

    protected $fillable = [
        'account_id', 'channel_id', 'contact_id', 'mode',
        'unread_count', 'last_inbound_at', 'last_message_at',
    ];

    protected function casts(): array
    {
        return [
            'last_inbound_at' => 'datetime',
            'last_message_at' => 'datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /** ¿Se puede enviar texto libre o solo plantillas aprobadas? */
    public function isCustomerWindowOpen(): bool
    {
        return $this->last_inbound_at !== null
            && $this->last_inbound_at->gt(now()->subHours(self::CUSTOMER_WINDOW_HOURS));
    }

    public function customerWindowExpiresAt(): ?Carbon
    {
        return $this->last_inbound_at?->copy()->addHours(self::CUSTOMER_WINDOW_HOURS);
    }
}
