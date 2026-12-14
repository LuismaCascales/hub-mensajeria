<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Conversation;
use App\Models\CrmApp;
use Illuminate\Http\Request;

abstract class ApiController extends Controller
{
    protected function crm(Request $request): CrmApp
    {
        return $request->attributes->get('crm');
    }

    /** Cuenta del CRM autenticado: un CRM nunca ve las cuentas de otro. */
    protected function account(Request $request, string $externalId): Account
    {
        return $this->crm($request)->accounts()->where('external_id', $externalId)->firstOrFail();
    }

    protected function conversation(Account $account, int|string $id): Conversation
    {
        return $account->conversations()->with(['channel', 'contact'])->findOrFail($id);
    }
}
