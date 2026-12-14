<?php

namespace App\Services\WhatsApp;

use RuntimeException;

class WhatsAppException extends RuntimeException
{
    public function __construct(string $message, public readonly array $error = [], public readonly int $httpStatus = 0)
    {
        parent::__construct($message);
    }
}
