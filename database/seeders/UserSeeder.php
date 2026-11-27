<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        // Usuarios de prueba con contraseña conocida (password123) y un superadmin:
        // nunca en producción. Allí el superadmin se crea a mano con una contraseña fuerte.
        if (app()->environment('production')) {
            $this->command?->warn('UserSeeder omitido en producción (crea cuentas con contraseña conocida).');

            return;
        }

        User::firstOrCreate(
            ['email' => 'admin@agrocontrol.com'],
            [
                'name' => 'Admin AgroControl',
                'nombre_completo' => 'Admin AgroControl',
                'email' => 'admin@agrocontrol.com',
                'password' => Hash::make('password123'),
                'plan_suscripcion' => 'premium',
                'rol' => 'propietario',
                'telefono' => '+51 999 888 777',
            ]
        );

        $admin = User::where('email', 'admin@agrocontrol.com')->first();
        $admin->update(['tenant_id' => $admin->id]);
        // Dueño de la plataforma: entra al panel /admin.
        $admin->forceFill(['es_superadmin' => true])->save();

        User::firstOrCreate(
            ['email' => 'agricultor@test.com'],
            [
                'name' => 'Carlos Mendoza',
                'nombre_completo' => 'Carlos Mendoza',
                'email' => 'agricultor@test.com',
                'password' => Hash::make('password123'),
                'plan_suscripcion' => 'premium',
                'rol' => 'propietario',
                'telefono' => '+51 987 654 321',
            ]
        );

        $agricultor = User::where('email', 'agricultor@test.com')->first();
        $agricultor->update(['tenant_id' => $agricultor->id]);

        User::firstOrCreate(
            ['email' => 'gratuito@test.com'],
            [
                'name' => 'Juan Gratis',
                'nombre_completo' => 'Juan Gratis',
                'email' => 'gratuito@test.com',
                'password' => Hash::make('password123'),
                'plan_suscripcion' => 'gratuito',
                'rol' => 'propietario',
                'telefono' => '+51 911 222 333',
            ]
        );

        $gratuito = User::where('email', 'gratuito@test.com')->first();
        $gratuito->update(['tenant_id' => $gratuito->id]);
    }
}
