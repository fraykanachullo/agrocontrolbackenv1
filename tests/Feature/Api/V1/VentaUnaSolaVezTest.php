<?php

namespace Tests\Feature\Api\V1;

use App\Models\Campana;
use App\Models\CosechaEnvio;
use App\Models\TransaccionFinanciera;
use App\Models\User;
use App\Services\ReporteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Una venta liquidada debe contar una sola vez en balance, tablero, cierre, reportes y teléfonos. */
class VentaUnaSolaVezTest extends TestCase
{
    use RefreshDatabase;

    private Campana $campana;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->premium()->create();
        $user->update(['tenant_id' => $user->id]);
        $this->actingAs($user, 'sanctum');
        $this->campana = Campana::factory()->create(['user_id' => $user->id, 'tenant_id' => $user->id]);
    }

    private function comprobarTotales(float $esperado): void
    {
        foreach (['balance', 'dashboard'] as $ruta) {
            $this->assertEquals($esperado, $this->getJson("/api/v1/campanas/{$this->campana->id}/{$ruta}")->assertOk()->json('data.total_recaudado'), $ruta);
        }
        $reporte = (new \ReflectionMethod(ReporteService::class, 'calcularBalance'))->invoke(app(ReporteService::class), $this->campana);
        $this->assertEquals($esperado, $reporte['total_recaudado'], 'reporte');
    }

    public function test_envio_liquidado_desde_el_telefono(): void
    {
        $envio = CosechaEnvio::factory()->create(['campana_id' => $this->campana->id, 'uuid_local' => 'e1', 'estado' => 'pendiente_de_liquidacion', 'monto_neto_final' => null]);
        TransaccionFinanciera::factory()->create(['campana_id' => $this->campana->id, 'uuid_local' => 't1', 'tipo' => 'ingreso', 'estado_pago' => 'pagado', 'monto' => 200]);

        $this->postJson('/api/v1/sync/cosechas-envios/liquidar', ['registros' => [[
            'uuid_local' => 'l1', 'cosecha_uuid' => 'e1', 'bruto_total' => 4000, 'descuentos_logistica' => 300, 'fecha_liquidacion' => '2026-12-15',
        ]]])->assertOk()->assertJsonCount(1, 'data.confirmados');

        $this->comprobarTotales(3900);

        // El teléfono recibe el despacho y su propio ingreso, no el que creó el servidor.
        $datos = $this->getJson('/api/v1/sync/pull?since=2020-01-01')->assertOk()->json('data');
        $this->assertSame(['t1'], array_column($datos['transacciones'], 'uuid_local'));
        $this->assertEquals(3700, $datos['cosechas_envios'][0]['monto_neto_final']);

        $this->postJson("/api/v1/campanas/{$this->campana->id}/cerrar")->assertOk();
        $this->assertEquals(3900, $this->campana->fresh()->balance_neto_final);
        $this->assertSame($envio->id, TransaccionFinanciera::whereNull('uuid_local')->sole()->cosecha_envio_id);
    }

    public function test_venta_en_parcela_y_envio_que_llega_ya_liquidado(): void
    {
        $this->postJson("/api/v1/campanas/{$this->campana->id}/cosechas-envios", [
            'tipo_venta' => 'parcela', 'cantidad_unidades' => 10, 'precio_unitario' => 50, 'fecha_envio' => '2026-12-10',
        ])->assertCreated();
        $this->comprobarTotales(500);

        $this->postJson('/api/v1/sync/cosechas-envios', ['registros' => [[
            'uuid_local' => 'e2', 'campana_id' => $this->campana->id, 'tipo_venta' => 'mercado', 'cantidad_unidades' => 1,
            'estado' => 'liquidado', 'monto_neto_final' => 100, 'fecha_envio' => '2026-12-10', 'fecha_liquidacion' => '2026-12-11',
        ]]])->assertOk()->assertJsonCount(1, 'data.confirmados');
        $this->comprobarTotales(600);
    }
}
