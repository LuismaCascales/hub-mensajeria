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

    public const BOT = 'bot';

    public const HUMAN = 'human';

    protected $attributes = ['mode' => self::BOT];

    protected $fillable = [
        'account_id', 'channel_id', 'contact_id', 'mode', 'bot_resumes_at', 'bot_last_message_id',
        'unread_count', 'last_inbound_at', 'last_message_at',
    ];

    protected function casts(): array
    {
        return [
            'bot_resumes_at' => 'datetime',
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

    /** Una persona se hace cargo: el bot calla y vuelve pasadas $resumeAfterHours (null = nunca solo). */
    public function pauseBot(?int $resumeAfterHours): void
    {
        $this->update([
            'mode' => self::HUMAN,
            'bot_resumes_at' => $resumeAfterHours === null ? null : now()->addHours($resumeAfterHours),
        ]);
    }

    public function resumeBot(): void
    {
        $this->update(['mode' => self::BOT, 'bot_resumes_at' => null]);
    }

    /** Modo real ahora mismo: si ya ha vencido la pausa, vuelve a mandar el bot. */
    public function currentMode(): string
    {
        return $this->mode === self::HUMAN && $this->bot_resumes_at?->isPast() ? self::BOT : $this->mode;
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
