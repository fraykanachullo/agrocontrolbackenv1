<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Un usuario suspendido desde el panel no puede usar la API (incluida la sincronización). */
class EnsureUserIsNotSuspended
{
    public const MENSAJE = 'Tu cuenta está suspendida. Comunícate con soporte de AgroControl para reactivarla.';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->estaSuspendido()) {
            return self::respuesta();
        }

        return $next($request);
    }

    public static function respuesta(): Response
    {
        return response()->json([
            'success' => false,
            'message' => self::MENSAJE,
            'cuenta_suspendida' => true,
        ], 403);
    }
}
