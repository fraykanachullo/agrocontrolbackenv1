<?php

namespace App\Http\Middleware;

use App\Models\Dispositivo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Anota el último contacto del teléfono en cada llamada a /api/v1/sync/*.
 * La versión llega (si la app la manda) en el header X-App-Version.
 */
class RegistrarDispositivo
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            $version = trim((string) $request->header('X-App-Version', ''));

            Dispositivo::updateOrCreate(
                ['user_id' => $user->id, 'version_app' => $version !== '' ? mb_substr($version, 0, 50) : null],
                [
                    'ultima_ruta' => mb_substr($request->path(), 0, 100),
                    'ultimo_contacto' => now(),
                ]
            );
        }

        return $next($request);
    }
}
