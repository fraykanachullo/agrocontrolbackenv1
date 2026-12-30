<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Un id que no es número es una dirección que no existe (404), no un error 500.
        Route::pattern('id', '[0-9]{1,18}');
        Route::pattern('campanaId', '[0-9]{1,18}');

        // Una sincronización completa usa unas pocas peticiones.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));

        // La app pide copiar el código, así que el correo lo muestra tal cual.
        ResetPassword::toMailUsing(fn ($usuario, string $codigo) => (new MailMessage)
            ->subject('Tu código para cambiar la contraseña de AgroControl')
            ->view(['correo.recuperar', 'correo.recuperar-texto'], [
                'nombre' => $usuario->name,
                'codigo' => $codigo,
                'minutos' => config('auth.passwords.users.expire'),
            ]));
    }
}
