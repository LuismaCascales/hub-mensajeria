<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class BotSettings extends Model
{
    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    protected $table = 'bot_settings';

    protected $fillable = [
        'is_enabled', 'ai_enabled', 'active_when', 'hours', 'menu', 'keywords',
        'clinic_info', 'tone', 'handoff_message', 'resume_after_hours',
    ];

    protected $attributes = [
        'is_enabled' => false,
        'ai_enabled' => true,
        'active_when' => 'always',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'ai_enabled' => 'boolean',
            'hours' => 'array',
            'menu' => 'array',
            'keywords' => 'array',
            'resume_after_hours' => 'integer',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** ¿Está abierta la clínica? null si no ha configurado su horario. */
    public function isOpen(?Carbon $at = null): ?bool
    {
        if (! $this->hours) {
            return null;
        }

        $local = ($at ?? now())->copy()->setTimezone($this->account->timezone);
        $time = $local->format('H:i');

        foreach ($this->hours[self::DAYS[$local->dayOfWeekIso - 1]] ?? [] as $range) {
            if ($time >= $range['open'] && $time < $range['close']) {
                return true;
            }
        }

        return false;
    }

    /** ¿Debe contestar el bot en este momento, según su configuración? */
    public function isActiveNow(): bool
    {
        return $this->is_enabled && match ($this->active_when) {
            'open' => $this->isOpen() === true,
            'closed' => $this->isOpen() === false,
            default => true,
        };
    }
}
