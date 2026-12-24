<?php

return [

    // Horas que calla el bot tras intervenir una persona, si la cuenta no tiene configuración.
    'resume_after_hours' => 12,

    // Segundos de espera antes de contestar, para juntar varios mensajes seguidos del cliente.
    'reply_delay' => (int) env('BOT_REPLY_DELAY', 4),

    // Si la cola ha estado parada más de estos minutos, no se contesta tarde: se avisa a una persona.
    'max_delay_minutes' => 15,

    // Últimos mensajes de la conversación que ve la IA.
    'history_messages' => 12,

    // IA (Claude). La clave es del hub y solo se lee del entorno.
    'ai' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('BOT_AI_MODEL', 'claude-haiku-5-5'),
        'effort' => env('BOT_AI_EFFORT', 'medium'), // low | medium | high
        'max_tokens' => 4000, // incluye el razonamiento del modelo
        'timeout' => 20,
    ],

    'texts' => [
        'handoff' => 'Te paso con una persona del equipo. Te responderá por aquí lo antes posible.',
        'handoff_closed' => 'Ahora mismo estamos cerrados. He avisado al equipo y te responderá por aquí en cuanto abramos.',
        'emergency' => 'Si es una urgencia médica, llama al 112. Si estás pensando en hacerte daño, llama al 024: atienden las 24 horas. He avisado al equipo, pero no esperes a que te contesten por aquí.',
        'menu_button' => 'Ver opciones',
    ],

];
