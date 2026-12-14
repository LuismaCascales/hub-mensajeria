<?php

namespace Tests\Unit;

use App\Jobs\ProcessMetaWebhook;
use App\Support\CrmWebhookSignature;
use PHPUnit\Framework\TestCase;

class ExtractTextTest extends TestCase
{
    public function test_extracts_readable_text_from_whatsapp_message_types(): void
    {
        $this->assertSame('Hola', ProcessMetaWebhook::extractText(['type' => 'text', 'text' => ['body' => 'Hola']]));
        $this->assertSame('Confirmo', ProcessMetaWebhook::extractText(['type' => 'button', 'button' => ['text' => 'Confirmo', 'payload' => 'x']]));
        $this->assertSame('Cancelar', ProcessMetaWebhook::extractText(['type' => 'interactive', 'interactive' => ['button_reply' => ['id' => 'c', 'title' => 'Cancelar']]]));
        $this->assertSame('Martes', ProcessMetaWebhook::extractText(['type' => 'interactive', 'interactive' => ['list_reply' => ['id' => 'm', 'title' => 'Martes']]]));
        $this->assertSame('Mi informe', ProcessMetaWebhook::extractText(['type' => 'document', 'document' => ['caption' => 'Mi informe']]));
        $this->assertNull(ProcessMetaWebhook::extractText(['type' => 'audio', 'audio' => ['id' => '1']]));
    }

    public function test_crm_webhook_signature_round_trip(): void
    {
        $sig = CrmWebhookSignature::sign('{"a":1}', 'secreto');

        $this->assertTrue(CrmWebhookSignature::verify('{"a":1}', 'secreto', $sig));
        $this->assertFalse(CrmWebhookSignature::verify('{"a":2}', 'secreto', $sig));
        $this->assertFalse(CrmWebhookSignature::verify('{"a":1}', 'otro', $sig));
        $this->assertFalse(CrmWebhookSignature::verify('{"a":1}', 'secreto', null));
    }
}
