<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/** No acepta archivos cuando queda poco disco (ver config/agrocontrol.php). */
class EspacioEnDisco
{
    public function handle(Request $request, Closure $next): Response
    {
        $libre = disk_free_space(storage_path());

        if ($libre !== false && $libre < config('agrocontrol.disco_minimo_mb') * 1024 * 1024) {
            Log::error('Poco espacio en disco: se rechazó un archivo.');

            return response()->json([
                'success' => false,
                'message' => 'El servidor no tiene espacio por ahora. Tu información sigue en tu teléfono; inténtalo más tarde.',
            ], 507);
        }

        return $next($request);
    }
}
