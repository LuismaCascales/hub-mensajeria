<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountController extends ApiController
{
    /** Alta o actualización de una cuenta (clínica) desde el CRM. */
    public function upsert(Request $request, string $externalId): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'timezone' => ['sometimes', 'timezone:all'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $account = $this->crm($request)->accounts()->updateOrCreate(['external_id' => $externalId], $data);

        return response()->json(['data' => $this->present($account->fresh('channels'))], $account->wasRecentlyCreated ? 201 : 200);
    }

    public function show(Request $request, string $externalId): JsonResponse
    {
        return response()->json(['data' => $this->present($this->account($request, $externalId)->load('channels'))]);
    }

    private function present($account): array
    {
        return [
            'external_id' => $account->external_id,
            'name' => $account->name,
            'timezone' => $account->timezone,
            'is_active' => $account->is_active,
            'channels' => $account->channels->map(fn ($c) => [
                'type' => $c->type,
                'display_name' => $c->display_name,
                'display_phone' => $c->display_phone,
                'is_active' => $c->is_active,
            ])->values(),
        ];
    }
}
