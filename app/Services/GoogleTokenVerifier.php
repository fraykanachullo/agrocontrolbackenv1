<?php

namespace App\Services;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Comprueba la firma y los datos del token de identidad que entrega Google a la app. */
class GoogleTokenVerifier
{
    private const CLAVES = 'https://www.googleapis.com/oauth2/v3/certs';

    /** @return array{sub:string, email:string, name:string}|null null si el token no es válido para AgroControl */
    public function verificar(string $token): ?array
    {
        $cliente = config('services.google.client_id');
        if (! $cliente) {
            return null;
        }

        try {
            $claves = Cache::remember('google_jwks', now()->addHour(), fn () => Http::timeout(10)->get(self::CLAVES)->throw()->json());
            $datos = (array) JWT::decode($token, JWK::parseKeySet($claves, 'RS256'));
        } catch (\Throwable) {
            return null;
        }

        $valido = ($datos['aud'] ?? null) === $cliente
            && in_array($datos['iss'] ?? null, ['accounts.google.com', 'https://accounts.google.com'], true)
            && isset($datos['exp'])
            && ($datos['email_verified'] ?? false) === true
            && ! empty($datos['sub']) && ! empty($datos['email']);

        return $valido ? [
            'sub' => (string) $datos['sub'],
            'email' => mb_strtolower((string) $datos['email']),
            'name' => (string) ($datos['name'] ?? $datos['email']),
        ] : null;
    }
}
