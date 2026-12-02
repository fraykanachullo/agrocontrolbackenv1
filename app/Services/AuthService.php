<?php

namespace App\Services;

use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class AuthService
{
    public function __construct(
        protected UserRepositoryInterface $userRepo,
        protected GoogleTokenVerifier $google,
    ) {}

    public function register(array $data): array
    {
        $user = $this->userRepo->create([
            'name' => $data['nombre_completo'],
            'nombre_completo' => $data['nombre_completo'],
            'email' => $data['correo_electronico'],
            'password' => Hash::make($data['password']),
            'plan_suscripcion' => 'gratuito',
            'rol' => 'propietario',
        ]);

        $user->update(['tenant_id' => $user->id]);

        $token = $user->createToken('auth_token')->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
            'token_type' => 'Bearer',
        ];
    }

    public function login(string $email, string $password): array
    {
        $user = $this->userRepo->findByEmail($email);

        if (!$user || !Hash::check($password, $user->password)) {
            return ['error' => true];
        }

        if ($user->estaSuspendido()) {
            return ['suspendido' => true];
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
            'token_type' => 'Bearer',
        ];
    }

    /** Entra con Google; si la cuenta no existe, la crea en plan gratuito. */
    public function loginGoogle(string $idToken): array
    {
        $datos = $this->google->verificar($idToken);

        if ($datos === null) {
            return ['error' => true];
        }

        $user = User::where('google_id', $datos['sub'])->first()
            ?? User::whereRaw('lower(email) = ?', [$datos['email']])->first();

        if ($user?->estaSuspendido()) {
            return ['suspendido' => true];
        }

        // El superadmin no entra por la app con Google.
        if ($user?->es_superadmin) {
            return ['error' => true];
        }

        if ($user === null) {
            $user = $this->userRepo->create([
                'name' => $datos['name'],
                'nombre_completo' => $datos['name'],
                'email' => $datos['email'],
                'password' => Hash::make(Str::random(40)),
                'plan_suscripcion' => 'gratuito',
                'rol' => 'propietario',
            ]);
            $user->update(['tenant_id' => $user->id]);
        } elseif ($user->google_id !== null && $user->google_id !== $datos['sub']) {
            return ['error' => true];
        } elseif ($user->google_id === null && $user->email_verified_at === null) {
            // Nadie comprobó que quien creó esta cuenta fuera dueño del correo. Google sí lo
            // comprueba: se anula la contraseña y las sesiones anteriores.
            $user->forceFill(['password' => Hash::make(Str::random(40))]);
            $user->tokens()->delete();
        }

        $user->forceFill([
            'google_id' => $datos['sub'],
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        return [
            'user' => $user,
            'token' => $user->createToken('auth_token')->plainTextToken,
            'token_type' => 'Bearer',
        ];
    }

    public function forgotPassword(string $email): string
    {
        return Password::broker()->sendResetLink(['email' => $email]);
    }

    public function resetPassword(string $email, string $token, string $password): string
    {
        return Password::broker()->reset(
            [
                'email' => $email,
                'token' => $token,
                'password' => $password,
                'password_confirmation' => $password,
            ],
            function ($user, $password) {
                // Llegó por el enlace del correo: queda comprobado que es suyo.
                $user->forceFill([
                    'password' => Hash::make($password),
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->save();

                $user->tokens()->delete();

                event(new PasswordReset($user));
            }
        );
    }
}
