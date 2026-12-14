<?php

namespace App\Support;

/**
 * Firma de los avisos que el hub envía a los CRMs. El CRM debe calcular
 * hash_hmac('sha256', $cuerpoCrudo, $webhookSecret) y compararlo (con
 * hash_equals) con la cabecera X-Hub-Signature, quitando el prefijo "sha256=".
 */
class CrmWebhookSignature
{
    public const HEADER = 'X-Hub-Signature';

    public static function sign(string $body, string $secret): string
    {
        return 'sha256='.hash_hmac('sha256', $body, $secret);
    }

    public static function verify(string $body, string $secret, ?string $header): bool
    {
        return is_string($header) && hash_equals(self::sign($body, $secret), $header);
    }
}
