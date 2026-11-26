<?php

namespace App\Http\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** El panel siempre en español (la API no cambia de idioma). */
class IdiomaPanelAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale('es');
        Carbon::setLocale('es');

        return $next($request);
    }
}
