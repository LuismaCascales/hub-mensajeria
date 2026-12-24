<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

class WebhookEvent extends Model
{
    use MassPrunable;

    protected $fillable = ['source', 'payload', 'processed_at', 'error'];

    protected function casts(): array
    {
        return [
            'payload' => 'encrypted:array',
            'processed_at' => 'datetime',
        ];
    }

    /** Copias ya procesadas y caducadas; las que fallaron se conservan. */
    public function prunable(): Builder
    {
        $days = config('operations.webhook_events_retention_days');

        return static::query()
            ->when($days <= 0, fn (Builder $q) => $q->whereRaw('1 = 0'))
            ->whereNotNull('processed_at')
            ->where('processed_at', '<', now()->subDays($days));
    }
}
