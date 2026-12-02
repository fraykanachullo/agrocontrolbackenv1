<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class GoogleLoginTest extends TestCase
{
    use RefreshDatabase;

    private string $clave;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.client_id' => 'agrocontrol.apps.googleusercontent.com']);

        // Par de claves creado para cada prueba en lugar de las de Google (no se guarda
        // ninguna llave privada en el repositorio). El .cnf mínimo es para OpenSSL en Windows.
        $cnf = sys_get_temp_dir() . '/agrocontrol_openssl_prueba.cnf';
        file_put_contents($cnf, "[req]\ndistinguished_name=dn\n[dn]\n");
        $opciones = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'config' => $cnf];
        $par = openssl_pkey_new($opciones);
        openssl_pkey_export($par, $pem, null, $opciones);
        $this->clave = $pem;
        $rsa = openssl_pkey_get_details($par)['rsa'];
        $b64 = fn (string $v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        Cache::put('google_jwks', ['keys' => [[
            'kid' => 'k1', 'kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'n' => $b64($rsa['n']), 'e' => $b64($rsa['e']),
        ]]], 3600);
    }

    private function token(array $extra = []): string
    {
        return JWT::encode(array_merge([
            'iss' => 'https://accounts.google.com',
            'aud' => 'agrocontrol.apps.googleusercontent.com',
            'sub' => '1001',
            'email' => 'Rosa@Gmail.com',
            'email_verified' => true,
            'name' => 'Rosa Quispe',
            'iat' => time(),
            'exp' => time() + 3600,
        ], $extra), $this->clave, 'RS256', 'k1');
    }

    private function entrar(array $extra = [])
    {
        return $this->postJson('/api/v1/auth/google', ['id_token' => $this->token($extra)]);
    }

    public function test_la_primera_vez_crea_la_cuenta_gratuita_con_su_tenant(): void
    {
        $this->entrar()->assertOk()->assertJsonPath('data.user.email', 'rosa@gmail.com')->assertJsonStructure(['data' => ['token']]);

        $user = User::sole();
        $this->assertSame('gratuito', $user->plan_suscripcion);
        $this->assertSame($user->id, (int) $user->tenant_id);
        $this->assertSame('1001', $user->google_id);

        $this->entrar()->assertOk();
        $this->assertSame(1, User::count());
    }

    public function test_rechaza_tokens_que_no_son_para_agrocontrol(): void
    {
        $this->entrar(['aud' => 'otra-app'])->assertUnprocessable();
        $this->entrar(['iss' => 'https://malo.com'])->assertUnprocessable();
        $this->entrar(['exp' => time() - 10])->assertUnprocessable();
        $this->entrar(['email_verified' => false])->assertUnprocessable();
        $this->postJson('/api/v1/auth/google', ['id_token' => 'basura'])->assertUnprocessable();
        $this->assertSame(0, User::count());
    }

    public function test_une_la_cuenta_del_mismo_correo_y_anula_la_contrasena_sin_comprobar(): void
    {
        $user = User::factory()->create(['email' => 'rosa@gmail.com', 'password' => Hash::make('clave-ajena')]);
        $user->forceFill(['tenant_id' => $user->id, 'email_verified_at' => null])->save();
        $user->createToken('viejo');

        $this->entrar()->assertOk()->assertJsonPath('data.user.id', $user->id);

        $this->assertFalse(Hash::check('clave-ajena', $user->fresh()->password));
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_si_el_correo_ya_estaba_comprobado_conserva_la_contrasena(): void
    {
        $user = User::factory()->create(['email' => 'rosa@gmail.com', 'password' => Hash::make('mi-clave')]);
        $user->forceFill(['tenant_id' => $user->id, 'email_verified_at' => now()])->save();

        $this->entrar()->assertOk();

        $this->assertTrue(Hash::check('mi-clave', $user->fresh()->password));
    }

    public function test_un_suspendido_y_un_superadmin_no_entran_con_google(): void
    {
        $user = User::factory()->create(['email' => 'rosa@gmail.com']);
        $user->forceFill(['tenant_id' => $user->id, 'suspendido_en' => now()])->save();
        $this->entrar()->assertForbidden()->assertJsonPath('cuenta_suspendida', true);

        $user->forceFill(['suspendido_en' => null, 'es_superadmin' => true])->save();
        $this->entrar()->assertUnprocessable();
    }

    public function test_sin_configurar_google_no_deja_entrar(): void
    {
        config(['services.google.client_id' => null]);
        $this->entrar()->assertUnprocessable();
    }
}
