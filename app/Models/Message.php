<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    public const IN = 'in';

    public const OUT = 'out';

    /** Orden de los estados de WhatsApp: nunca se retrocede (p. ej. de read a delivered). */
    public const STATUS_RANK = ['queued' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3];

    protected $fillable = [
        'conversation_id', 'direction', 'type', 'body', 'payload',
        'provider_message_id', 'status', 'error', 'sent_by', 'reference',
    ];

    protected function casts(): array
    {
        // Contenido de mensajes = posibles datos de salud: cifrado en BD.
        return [
            'body' => 'encrypted',
            'payload' => 'encrypted:array',
            'error' => 'encrypted:array',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * Botón u opción de lista que ha pulsado el cliente, o null.
     *
     * @return array{id: ?string, title: ?string}|null
     */
    public function reply(): ?array
    {
        if ($this->direction !== self::IN) {
            return null;
        }

        if ($this->type === 'button') { // botón de una plantilla
            return ['id' => $this->payload['button']['payload'] ?? null, 'title' => $this->payload['button']['text'] ?? null];
        }

        $reply = $this->payload['interactive']['button_reply'] ?? $this->payload['interactive']['list_reply'] ?? null;

        return $reply ? ['id' => $reply['id'] ?? null, 'title' => $reply['title'] ?? null] : null;
    }

    public function applyStatus(string $status, ?array $error = null): bool
    {
        if ($this->status === 'failed') {
            return false;
        }

        if ($status !== 'failed') {
            $current = self::STATUS_RANK[$this->status] ?? -1;
            $new = self::STATUS_RANK[$status] ?? -1;
            if ($new <= $current) {
                return false;
            }
        }

        $this->status = $status;
        if ($error) {
            $this->error = $error;
        }

        return $this->save();
    }
}
