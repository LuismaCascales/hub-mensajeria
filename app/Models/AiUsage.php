<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Consumo de una llamada a la IA. Nunca guarda contenido de mensajes. */
class AiUsage extends Model
{
    protected $fillable = [
        'account_id', 'conversation_id', 'model', 'input_tokens',
        'output_tokens', 'cache_read_tokens', 'cache_write_tokens',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
