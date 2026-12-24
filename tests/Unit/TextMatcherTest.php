<?php

namespace Tests\Unit;

use App\Services\Bot\TextMatcher;
use PHPUnit\Framework\TestCase;

class TextMatcherTest extends TestCase
{
    public function test_detects_requests_for_a_person(): void
    {
        foreach (['Quiero hablar con una persona', '¿Me puede llamar alguien?', 'pásame con recepción', 'humano', 'No quiero un robot'] as $text) {
            $this->assertTrue(TextMatcher::asksForPerson($text), $text);
        }
        foreach (['¿Cuánto cuesta por persona?', 'Hola', '¿Cómo puedo llamar?'] as $text) {
            $this->assertFalse(TextMatcher::asksForPerson($text), $text);
        }
    }

    public function test_detects_emergencies_and_complaints(): void
    {
        foreach (['Es urgente, no puedo respirar', 'tengo un dolor fuerte en el pecho', '¡Es una urgencia!', 'pienso en suicidarme'] as $text) {
            $this->assertTrue(TextMatcher::isEmergency($text), $text);
        }
        $this->assertFalse(TextMatcher::isEmergency('¿Atendéis urgencias los sábados?'));
        $this->assertTrue(TextMatcher::isComplaint('Voy a poner una reclamación'));
        $this->assertFalse(TextMatcher::isComplaint('¿Qué precio tiene?'));
    }
}
