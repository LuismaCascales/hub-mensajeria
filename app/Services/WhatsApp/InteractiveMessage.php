<?php

namespace App\Services\WhatsApp;

/**
 * Mensajes con botones (hasta 3) o con lista desplegable (hasta 10 opciones),
 * en el formato y con los límites de la WhatsApp Cloud API.
 */
class InteractiveMessage
{
    public const MAX_BUTTONS = 3;

    public const MAX_ROWS = 10;

    public const BUTTON_TITLE = 20;

    public const ROW_TITLE = 24;

    public const ROW_DESCRIPTION = 72;

    /** @param  list<array{id: string, title: string}>  $buttons */
    public static function buttons(string $text, array $buttons): array
    {
        return [
            'type' => 'button',
            'body' => ['text' => $text],
            'action' => ['buttons' => array_map(fn ($b) => [
                'type' => 'reply',
                'reply' => ['id' => $b['id'], 'title' => $b['title']],
            ], array_values($buttons))],
        ];
    }

    /** @param  list<array{title: string, rows: list<array{id: string, title: string, description?: ?string}>}>  $sections */
    public static function list(string $text, string $button, array $sections): array
    {
        return [
            'type' => 'list',
            'body' => ['text' => $text],
            'action' => [
                'button' => $button,
                'sections' => array_map(fn ($s) => [
                    'title' => $s['title'],
                    'rows' => array_map(fn ($r) => array_filter([
                        'id' => $r['id'],
                        'title' => $r['title'],
                        'description' => $r['description'] ?? null,
                    ], fn ($v) => $v !== null), array_values($s['rows'])),
                ], array_values($sections)),
            ],
        ];
    }

    /** Reglas de validación de "buttons" y "list" en la API de envío. */
    public static function rules(): array
    {
        return [
            'buttons' => ['sometimes', 'required', 'prohibits:template,list', 'list', 'max:'.self::MAX_BUTTONS, function ($attribute, $value, $fail) {
                if (mb_strlen((string) request('text')) > 1024) {
                    $fail('Un texto con botones no puede pasar de 1024 caracteres.');
                }
            }],
            'buttons.*.id' => ['required', 'string', 'max:256', 'distinct', 'not_regex:/^bot:/'],
            'buttons.*.title' => ['required', 'string', 'max:'.self::BUTTON_TITLE, 'distinct'],
            'list' => ['sometimes', 'required', 'prohibits:template,buttons', 'array', function ($attribute, $value, $fail) {
                $sections = is_array($value['sections'] ?? null) ? $value['sections'] : [];
                if (collect($sections)->sum(fn ($s) => is_array($s['rows'] ?? null) ? count($s['rows']) : 0) > self::MAX_ROWS) {
                    $fail('Una lista admite como máximo '.self::MAX_ROWS.' opciones en total.');
                }
            }],
            'list.button' => ['required_with:list', 'string', 'max:20'],
            'list.sections' => ['required_with:list', 'list', 'max:10'],
            'list.sections.*.title' => ['required', 'string', 'max:24'],
            'list.sections.*.rows' => ['required', 'list'],
            'list.sections.*.rows.*.id' => ['required', 'string', 'max:200', 'distinct', 'not_regex:/^bot:/'],
            'list.sections.*.rows.*.title' => ['required', 'string', 'max:'.self::ROW_TITLE],
            'list.sections.*.rows.*.description' => ['nullable', 'string', 'max:'.self::ROW_DESCRIPTION],
        ];
    }
}
