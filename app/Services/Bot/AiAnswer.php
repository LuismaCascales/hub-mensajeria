<?php

namespace App\Services\Bot;

/** Lo que propone la IA: una respuesta para el cliente o pasar a una persona. */
final class AiAnswer
{
    private function __construct(public readonly ?string $reply, public readonly ?string $handoffReason) {}

    public static function reply(string $text): self
    {
        return new self($text, null);
    }

    public static function handoff(string $reason): self
    {
        return new self(null, $reason);
    }
}
