<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

/** El superadmin de producción se crea a mano; la contraseña nunca queda en un archivo. */
class CrearSuperadmin extends Command
{
    protected $signature = 'admin:crear {correo}';

    protected $description = 'Crea la cuenta de superadministrador del panel.';

    public function handle(): int
    {
        $correo = mb_strtolower($this->argument('correo'));
        $nombre = $this->ask('Nombre');
        $clave = $this->secret('Contraseña (mínimo 12 caracteres)');

        $v = Validator::make(
            ['correo' => $correo, 'nombre' => $nombre, 'clave' => $clave],
            ['correo' => 'required|email|unique:users,email', 'nombre' => 'required|string|max:150', 'clave' => 'required|string|min:12'],
            ['correo.unique' => 'Ya existe una cuenta con ese correo.', 'clave.min' => 'La contraseña debe tener al menos 12 caracteres.'],
        );

        if ($v->fails()) {
            $this->error($v->errors()->first());

            return self::FAILURE;
        }

        if ($this->secret('Repite la contraseña') !== $clave) {
            $this->error('Las contraseñas no coinciden.');

            return self::FAILURE;
        }

        $user = User::create(['name' => $nombre, 'nombre_completo' => $nombre, 'email' => $correo, 'password' => Hash::make($clave), 'rol' => 'propietario']);
        $user->forceFill(['tenant_id' => $user->id, 'es_superadmin' => true, 'email_verified_at' => now()])->save();

        $this->info("Superadmin {$correo} creado.");

        return self::SUCCESS;
    }
}
