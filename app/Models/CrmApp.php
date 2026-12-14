<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CrmApp extends Model
{
    protected $fillable = ['name', 'slug', 'api_token_hash', 'webhook_url', 'webhook_secret', 'is_active'];

    protected $hidden = ['api_token_hash', 'webhook_secret'];

    protected function casts(): array
    {
        return [
            'webhook_secret' => 'encrypted',
            'is_active' => 'boolean',
        ];
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Crea un CRM y devuelve [crm, token en claro]. El token solo se puede
     * ver aquí: en la base de datos queda su hash.
     *
     * @return array{0: self, 1: string}
     */
    public static function register(string $name, ?string $webhookUrl = null): array
    {
        $token = 'hub_'.Str::random(48);

        $crm = self::create([
            'name' => $name,
            'slug' => Str::slug($name),
            'api_token_hash' => self::hashToken($token),
            'webhook_url' => $webhookUrl,
            'webhook_secret' => Str::random(48),
        ]);

        return [$crm, $token];
    }

    public static function findByToken(string $token): ?self
    {
        return self::where('api_token_hash', self::hashToken($token))->where('is_active', true)->first();
    }
}
