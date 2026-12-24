<?php

namespace App\Http\Controllers\Api;

use App\Models\Account;
use App\Models\BotSettings;
use App\Services\WhatsApp\InteractiveMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BotController extends ApiController
{
    public function show(Request $request, string $externalId): JsonResponse
    {
        return $this->respond($this->settings($this->account($request, $externalId)));
    }

    /** Cambia solo los campos enviados; el resto se queda como estaba. */
    public function update(Request $request, string $externalId): JsonResponse
    {
        $settings = $this->settings($this->account($request, $externalId));

        $data = $request->validate([
            'is_enabled' => ['sometimes', 'boolean'],
            'ai_enabled' => ['sometimes', 'boolean'],
            'active_when' => ['sometimes', 'in:always,open,closed'],
            'hours' => ['sometimes', 'nullable', 'array:'.implode(',', BotSettings::DAYS)],
            'hours.*' => ['list', 'max:4'],
            'hours.*.*.open' => ['required', 'date_format:H:i'],
            'hours.*.*.close' => ['required', 'date_format:H:i', 'after:hours.*.*.open'],
            'menu' => ['sometimes', 'nullable', 'array'],
            'menu.text' => ['required_with:menu', 'string', 'max:1024'],
            'menu.button' => ['nullable', 'string', 'max:20'],
            'menu.options' => ['required_with:menu', 'list', 'max:'.InteractiveMessage::MAX_ROWS],
            'menu.options.*.id' => ['required', 'string', 'max:100', 'distinct'],
            'menu.options.*.title' => ['required', 'string', 'max:'.InteractiveMessage::ROW_TITLE, 'distinct:ignore_case'],
            'menu.options.*.description' => ['nullable', 'string', 'max:'.InteractiveMessage::ROW_DESCRIPTION],
            'menu.options.*.action' => ['required', 'in:reply,handoff'],
            'menu.options.*.reply' => ['required_if:menu.options.*.action,reply', 'nullable', 'string', 'max:4096'],
            'keywords' => ['sometimes', 'nullable', 'list', 'max:100'],
            'keywords.*.words' => ['required', 'list', 'max:30'],
            // Al menos una letra o cifra: si no, no podría coincidir con nada.
            'keywords.*.words.*' => ['required', 'string', 'max:100', 'regex:/[\pL\pN]/u'],
            'keywords.*.action' => ['required', 'in:reply,menu,handoff'],
            'keywords.*.reply' => ['required_if:keywords.*.action,reply', 'nullable', 'string', 'max:4096'],
            'clinic_info' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'tone' => ['sometimes', 'nullable', 'string', 'max:500'],
            'handoff_message' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'resume_after_hours' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:720'],
        ]);

        $settings->fill($data);

        if ($settings->active_when !== 'always' && ! array_filter($settings->hours ?? [])) {
            throw ValidationException::withMessages(['hours' => 'Hace falta el horario para que el bot dependa de si la clínica está abierta.']);
        }
        if (! $settings->menu && collect($settings->keywords)->contains('action', 'menu')) {
            throw ValidationException::withMessages(['menu' => 'Hay palabras clave que muestran el menú, pero no hay menú.']);
        }

        $settings->save();

        return $this->respond($settings);
    }

    /** Consumo de IA de la cuenta, por día (UTC) y modelo. Por defecto, los últimos 30 días. */
    public function usage(Request $request, string $externalId): JsonResponse
    {
        $data = $request->validate([
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $account = $this->account($request, $externalId);
        $to = Carbon::parse($data['to'] ?? now()->toDateString());
        $from = Carbon::parse($data['from'] ?? $to->copy()->subDays(29)->toDateString());

        $columns = ['input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens'];
        $days = $account->aiUsages()
            ->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->select([DB::raw('DATE(created_at) as date'), 'model', DB::raw('COUNT(*) as requests')])
            ->addSelect(array_map(fn ($c) => DB::raw("SUM($c) as $c"), $columns))
            ->groupBy(DB::raw('DATE(created_at)'), 'model')
            ->orderBy('date')
            ->toBase()
            ->get()
            ->map(fn ($row) => [
                'date' => $row->date,
                'model' => $row->model,
                'requests' => (int) $row->requests,
                ...collect($columns)->mapWithKeys(fn ($c) => [$c => (int) $row->$c])->all(),
            ]);

        return response()->json(['data' => [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'total' => collect(['requests', ...$columns])->mapWithKeys(fn ($c) => [$c => $days->sum($c)]),
            'days' => $days,
        ]]);
    }

    private function settings(Account $account): BotSettings
    {
        $settings = $account->botSettings ?? $account->botSettings()->make(['resume_after_hours' => config('bot.resume_after_hours')]);

        return $settings->setRelation('account', $account);
    }

    private function respond(BotSettings $settings): JsonResponse
    {
        return response()->json(['data' => [
            ...$settings->only($settings->getFillable()),
            // Falso si el hub no tiene clave de IA: solo funcionan menú y palabras clave.
            'ai_available' => (bool) config('bot.ai.key'),
        ]]);
    }
}
