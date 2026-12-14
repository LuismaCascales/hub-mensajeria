<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Channel extends Model
{
    public const WHATSAPP = 'whatsapp';

    public const INSTAGRAM = 'instagram';

    protected $fillable = [
        'account_id', 'type', 'provider_id', 'waba_id', 'display_name',
        'display_phone', 'access_token', 'onboarding', 'is_active',
    ];

    protected $hidden = ['access_token'];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'is_active' => 'boolean',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
