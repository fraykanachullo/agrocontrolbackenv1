<?php

namespace Tests\Feature\Api\V1;

use App\Models\Campana;
use App\Models\CosechaEnvio;
use App\Models\TransaccionFinanciera;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Fallas halladas en la auditoría de seguridad del 28-dic-2026. */
class EndurecimientoTest extends TestCase
{
    use RefreshDatabase;

    private User $yo;

    private Campana $mia;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->yo, $this->mia] = $this->usuarioConCampana();
        $this->actingAs($this->yo, 'sanctum');
    }

    private function usuarioConCampana(): array
    {
        $user = User::factory()->premium()->create();
        $user->update(['tenant_id' => $user->id]);

        return [$user, Campana::factory()->create(['user_id' => $user->id, 'tenant_id' => $user->id])];
    }

    private function gasto(array $extra)
    {
        return $this->postJson('/api/v1/sync/transacciones', ['registros' => [$extra + [
            'uuid_local' => fake()->uuid(), 'campana_id' => $this->mia->id, 'tipo' => 'gasto', 'monto' => 10, 'fecha' => '2026-12-01',
        ]]]);
    }

    private function envio(array $extra)
    {
        return $this->postJson('/api/v1/sync/cosechas-envios', ['registros' => [$extra + [
            'uuid_local' => fake()->uuid(), 'campana_id' => $this->mia->id, 'tipo_venta' => 'mercado', 'cantidad_unidades' => 10, 'fecha_envio' => '2026-12-01',
        ]]]);
    }

    public function test_la_sincronizacion_rechaza_montos_negativos_o_que_no_son_numeros(): void
    {
        foreach ([-5, 'abc', ['x']] as $monto) {
            $this->gasto(['monto' => $monto])->assertOk()->assertJsonCount(0, 'data.confirmados')->assertJsonCount(1, 'data.rechazados');
        }
        $this->envio(['cantidad_unidades' => -1])->assertOk()->assertJsonCount(0, 'data.confirmados');
        $this->envio(['detalles' => [['peso_kg' => -1]]])->assertOk()->assertJsonCount(0, 'data.confirmados');

        $this->assertDatabaseCount('transacciones_financieras', 0);
        $this->assertDatabaseCount('cosechas_envios', 0);
    }

    public function test_una_venta_con_perdida_si_se_sincroniza(): void
    {
        $this->envio(['estado' => 'liquidado', 'precio_unitario' => 1, 'descuentos_logistica' => 50, 'monto_neto_final' => -40])
            ->assertOk()->assertJsonCount(1, 'data.confirmados');

        $envio = CosechaEnvio::factory()->create(['campana_id' => $this->mia->id, 'uuid_local' => 'envio-1', 'estado' => 'pendiente_de_liquidacion']);
        $this->postJson('/api/v1/sync/cosechas-envios/liquidar', ['registros' => [[
            'uuid_local' => 'l1', 'cosecha_uuid' => $envio->uuid_local, 'bruto_total' => 10, 'descuentos_logistica' => 50, 'fecha_liquidacion' => '2026-12-02',
        ]]])->assertOk()->assertJsonCount(1, 'data.confirmados');
        $this->assertEquals(-40, $envio->fresh()->monto_neto_final);
    }

    public function test_un_registro_malo_no_filtra_sql_ni_impide_guardar_los_demas(): void
    {
        $respuesta = $this->postJson('/api/v1/sync/transacciones', ['registros' => [
            ['uuid_local' => 'a', 'campana_id' => $this->mia->id, 'tipo' => ['x'], 'monto' => 1, 'fecha' => '2026-12-01'],
            ['uuid_local' => 'b', 'campana_id' => $this->mia->id, 'tipo' => 'gasto', 'monto' => null, 'fecha' => '2026-12-01'],
            ['uuid_local' => 'c', 'campana_id' => $this->mia->id, 'tipo' => 'gasto', 'monto' => 7, 'fecha' => '2026-12-01'],
        ]])->assertOk()->assertJsonCount(1, 'data.confirmados')->assertJsonCount(2, 'data.rechazados');

        $this->assertDoesNotMatchRegularExpression('/SQLSTATE|insert into|normalizarTipo|\.php/i', $respuesta->getContent());
        $this->assertDatabaseHas('transacciones_financieras', ['uuid_local' => 'c', 'monto' => 7]);
    }

    public function test_los_registros_ajenos_se_niegan_sin_error_interno(): void
    {
        [, $ajena] = $this->usuarioConCampana();
        $gasto = TransaccionFinanciera::factory()->create(['campana_id' => $ajena->id, 'monto' => 100]);
        $envio = CosechaEnvio::factory()->create(['campana_id' => $ajena->id]);

        $this->putJson("/api/v1/transacciones/{$gasto->id}", ['monto' => 1])->assertForbidden();
        $this->deleteJson("/api/v1/transacciones/{$gasto->id}")->assertForbidden();
        $this->getJson("/api/v1/cosechas-envios/{$envio->id}")->assertForbidden();
        $this->patchJson("/api/v1/cosechas-envios/{$envio->id}/liquidar", ['precio_unitario' => 1, 'fecha_liquidacion' => '2026-12-02'])->assertForbidden();

        $this->assertEquals(100, $gasto->fresh()->monto);
    }

    public function test_id_que_no_es_numero_da_404_y_la_pagina_tiene_limite(): void
    {
        $this->getJson('/api/v1/campanas/abc')->assertNotFound();
        $this->getJson('/api/v1/campanas/99999999999999999999999')->assertNotFound();
        $this->getJson('/api/v1/campanas?per_page=1000000')->assertOk()->assertJsonPath('meta.per_page', 100);
        $this->getJson('/api/v1/campanas?per_page=-1')->assertOk()->assertJsonPath('meta.per_page', 1);
    }

    public function test_una_cuenta_tiene_limite_de_peticiones_por_minuto_y_no_afecta_a_otra(): void
    {
        for ($i = 0; $i < 120; $i++) {
            $this->getJson('/api/v1/auth/me')->assertOk();
        }
        $this->getJson('/api/v1/auth/me')->assertStatus(429);

        [$otro] = $this->usuarioConCampana();
        $this->actingAs($otro, 'sanctum')->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_no_acepta_archivos_si_queda_poco_disco(): void
    {
        Storage::fake('local');
        config(['agrocontrol.disco_minimo_mb' => PHP_INT_MAX >> 21]);

        $this->post('/api/v1/respaldos', [
            'archivo' => UploadedFile::fake()->createWithContent('r.zip', 'PKx'), 'sha256' => hash('sha256', 'PKx'),
        ], ['Accept' => 'application/json'])->assertStatus(507);

        $this->assertDatabaseCount('respaldos', 0);
    }

    public function test_ninguna_pagina_se_puede_incrustar_en_otra(): void
    {
        foreach (['/admin/login', '/api/v1/auth/me', '/reset-password/x'] as $ruta) {
            $this->get("https://localhost{$ruta}")
                ->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Strict-Transport-Security');
        }
    }
}
