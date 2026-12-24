<?php

namespace App\Services\Bot;

use Illuminate\Support\Str;

/** Reconoce palabras en los mensajes sin depender de tildes, mayúsculas ni signos. */
class TextMatcher
{
    private const GREETINGS = [
        'hola', 'buenas', 'buenos dias', 'buenas tardes', 'buenas noches', 'hey', 'hello', 'hi',
        'menu', 'opciones', 'inicio', 'empezar', 'ayuda',
        'hola buenas', 'hola buenos dias', 'hola buenas tardes', 'hola buenas noches', 'hola que tal',
    ];

    private const PERSON = 'persona|humano|agente|alguien|operador|operadora|recepcion|recepcionista|encargado|encargada';

    /** Urgencias y riesgo de autolesión: nunca se dejan en manos de la IA. */
    private const EMERGENCY = '/\b(emergencia|(es|tengo|una) (muy )?urgencia( medica)?|suicid\w*|quitarme la vida|hacerme dano|quiero morir(me)?'
        .'|no puedo respirar|me ahogo|dolor (muy )?(fuerte )?(en|de) (el )?pecho|infarto|ictus|he perdido el conocimiento)\b/';

    private const COMPLAINT = '/\b(hoja de reclamaciones|reclamacion|denuncia|denunciar\w*|demandar\w*|mi abogad[oa]|negligencia)\b/';

    public static function normalize(string $text): string
    {
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower(Str::ascii($text))));
    }

    /** ¿Aparece la palabra o frase entera dentro del texto? */
    public static function contains(string $text, string $phrase): bool
    {
        $phrase = self::normalize($phrase);

        return $phrase !== '' && str_contains(' '.self::normalize($text).' ', " {$phrase} ");
    }

    public static function isGreeting(string $text): bool
    {
        return in_array(self::normalize($text), self::GREETINGS, true);
    }

    public static function asksForPerson(string $text): bool
    {
        $text = self::normalize($text);

        return preg_match('/^('.self::PERSON.')$/', $text) === 1
            || preg_match('/\b(hablar|hable|contactar|comunicarme|pasame|paseme|pasarme|ponme|atienda|atender|llame|llamen|llamar)\b( \w+){0,4} ('.self::PERSON.')\b/', $text) === 1
            || preg_match('/\b(persona real|agente humano|no (quiero|hablo con) (un |una )?(bot|robot|maquina))\b/', $text) === 1;
    }

    public static function isEmergency(string $text): bool
    {
        return preg_match(self::EMERGENCY, self::normalize($text)) === 1;
    }

    public static function isComplaint(string $text): bool
    {
        return preg_match(self::COMPLAINT, self::normalize($text)) === 1;
    }
}
