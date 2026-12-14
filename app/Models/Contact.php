<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Contact extends Model
{
    protected $fillable = ['account_id', 'channel_type', 'external_id', 'name'];

    protected function casts(): array
    {
        return ['name' => 'encrypted'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
