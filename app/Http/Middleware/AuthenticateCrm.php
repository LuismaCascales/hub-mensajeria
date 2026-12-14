<?php

namespace App\Http\Middleware;

use App\Models\CrmApp;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Autentica al CRM con "Authorization: Bearer <token>". */
class AuthenticateCrm
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        $crm = $token ? CrmApp::findByToken($token) : null;

        if (! $crm) {
            return response()->json(['message' => 'Token no válido.', 'code' => 'unauthenticated'], 401);
        }

        $request->attributes->set('crm', $crm);

        return $next($request);
    }
}
