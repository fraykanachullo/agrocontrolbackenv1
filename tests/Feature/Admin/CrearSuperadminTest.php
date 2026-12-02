<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrearSuperadminTest extends TestCase
{
    use RefreshDatabase;

    public function test_crea_un_superadmin_que_entra_al_panel(): void
    {
        $this->artisan('admin:crear', ['correo' => 'Dueno@AgroControl.pe'])
            ->expectsQuestion('Nombre', 'Dueño')
            ->expectsQuestion('Contraseña (mínimo 12 caracteres)', 'una-clave-larga')
            ->expectsQuestion('Repite la contraseña', 'una-clave-larga')
            ->assertSuccessful();

        $user = User::where('email', 'dueno@agrocontrol.pe')->sole();
        $this->actingAs($user)->get('/admin')->assertOk();
    }

    public function test_rechaza_contrasenas_cortas(): void
    {
        $this->artisan('admin:crear', ['correo' => 'a@b.pe'])
            ->expectsQuestion('Nombre', 'A')
            ->expectsQuestion('Contraseña (mínimo 12 caracteres)', 'corta')
            ->assertFailed();

        $this->assertSame(0, User::count());
    }
}
