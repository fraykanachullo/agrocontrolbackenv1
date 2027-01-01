<?php

namespace Tests\Feature\Api\V1;

use App\Models\ActividadDiaria;
use App\Models\Campana;
use App\Models\CosechaEnvio;
use App\Models\EvidenciaFoto;
use App\Models\TransaccionFinanciera;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Las correcciones, cobros y borrados del teléfono deben quedar igual en el servidor. */
class SyncCambiosTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Campana $campana;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->user, $this->campana] = $this->cuenta();
        $this->actingAs($this->user, 'sanctum');
    }

    private function cuenta(): array
    {
        $user = User::factory()->premium()->create();
        $user->update(['tenant_id' => $user->id]);

        return [$user, Campana::factory()->create(['user_id' => $user->id, 'tenant_id' => $user->id, 'uuid_local' => fake()->uuid()])];
    }

    private function subir(string $ruta, array $registro, bool $aceptado = true): void
    {
        $this->postJson("/api/v1/sync/{$ruta}", ['registros' => [$registro]])->assertOk()
            ->assertJsonCount($aceptado ? 1 : 0, 'data.confirmados')->assertJsonCount($aceptado ? 0 : 1, 'data.rechazados');
    }

    private function recaudado(): float
    {
        $balance = $this->getJson("/api/v1/campanas/{$this->campana->id}/balance")->assertOk()->json('data');
        $tablero = $this->getJson("/api/v1/campanas/{$this->campana->id}/dashboard")->assertOk()->json('data');
        $this->assertEquals($balance['total_recaudado'], $tablero['total_recaudado']);
        $this->assertEquals($balance['cuentas_por_cobrar_pendientes'], $tablero['cuentas_por_cobrar_pendientes']);

        return (float) $balance['total_recaudado'];
    }

    public function test_un_gasto_corregido_queda_con_el_valor_nuevo(): void
    {
        $gasto = ['uuid_local' => fake()->uuid(), 'campana_uuid' => $this->campana->uuid_local, 'tipo' => 'gasto', 'monto' => 100, 'fecha' => '2026-12-01', 'estado_pago' => 'por_pagar'];
        $this->subir('transacciones', $gasto);
        $this->subir('transacciones', [...$gasto, 'monto' => 80, 'estado_pago' => 'pagado']);

        $fila = TransaccionFinanciera::sole();
        $this->assertEquals(80, $fila->monto);
        $this->assertSame('pagado', $fila->estado_pago);
    }

    public function test_cerrar_la_campana_llega_con_su_fecha(): void
    {
        $this->subir('campanas', ['uuid_local' => $this->campana->uuid_local, 'nombre' => 'Tomate', 'cultivo' => 'Tomate', 'extension' => 2, 'estado' => 'cerrada', 'fecha_cierre' => '2026-12-20']);
        $this->assertSame('2026-12-20', $this->campana->fresh()->fecha_cierre->format('Y-m-d'));
    }

    public function test_la_venta_se_corrige_se_cobra_y_cuenta_una_sola_vez(): void
    {
        $envio = [
            'uuid_local' => fake()->uuid(), 'campana_uuid' => $this->campana->uuid_local, 'tipo_venta' => 'mercado', 'cantidad_unidades' => 10,
            'mercado_destino' => 'Lima', 'estado' => 'pendiente', 'fecha_envio' => '2026-12-01', 'cobrado' => false,
            'detalles' => [['categoria' => 'Primera', 'cantidad_bultos' => 10, 'uuid_local' => fake()->uuid()]],
        ];
        $this->subir('cosechas-envios', $envio);
        $this->assertSame(0, TransaccionFinanciera::count());

        // Liquidada con merma: manda el neto del teléfono. Aún no se cobra.
        $liquidado = [...$envio, 'estado' => 'entregado', 'monto_neto_final' => 900, 'fecha_liquidacion' => '2026-12-05',
            'detalles' => [['categoria' => 'Primera', 'cantidad_bultos' => 10, 'precio_venta' => 100, 'monto_parcial' => 900, 'uuid_local' => fake()->uuid()]]];
        $this->subir('cosechas-envios', $liquidado);
        $this->assertSame(0.0, $this->recaudado());
        $this->assertEquals(900, $this->getJson("/api/v1/campanas/{$this->campana->id}/balance")->json('data.cuentas_por_cobrar_pendientes'));

        // Cobrada, y luego corregida otra vez.
        $this->subir('cosechas-envios', [...$liquidado, 'cobrado' => true, 'fecha_cobro' => '2026-12-08T10:00:00']);
        $this->assertSame(900.0, $this->recaudado());
        $this->subir('cosechas-envios', [...$liquidado, 'cobrado' => true, 'fecha_cobro' => '2026-12-08', 'monto_neto_final' => 850, 'detalles' => []]);
        $this->assertSame(850.0, $this->recaudado());
        $this->assertEquals(850, TransaccionFinanciera::sole()->monto);
        $this->assertSame(0, CosechaEnvio::sole()->detalles()->count());

        // El teléfono recibe el cobro, no el ingreso automático.
        $datos = $this->getJson('/api/v1/sync/pull?since=2020-01-01')->assertOk()->json('data');
        $this->assertTrue($datos['cosechas_envios'][0]['cobrado']);
        $this->assertSame([], $datos['transacciones']);
    }

    public function test_lo_borrado_en_el_telefono_se_borra_con_sus_fotos(): void
    {
        Storage::fake('public');
        $gasto = TransaccionFinanciera::factory()->create(['campana_id' => $this->campana->id, 'uuid_local' => fake()->uuid()]);
        $labor = ActividadDiaria::factory()->create(['campana_id' => $this->campana->id, 'uuid_local' => fake()->uuid()]);
        Storage::disk('public')->put('evidencias/a.jpg', 'x');
        EvidenciaFoto::create(['relacion_id' => $gasto->id, 'relacion_tipo' => 'transaccion', 'ruta_archivo' => 'evidencias/a.jpg']);
        EvidenciaFoto::create(['relacion_id' => $gasto->id, 'relacion_tipo' => 'actividad', 'ruta_archivo' => 'evidencias/otra.jpg']);

        $this->subir('eliminar', ['uuid_local' => $gasto->uuid_local, 'tabla' => 'transacciones']);
        $this->subir('eliminar', ['uuid_local' => $gasto->uuid_local, 'tabla' => 'transacciones']); // repetido: no falla
        $this->assertSame('evidencias/otra.jpg', EvidenciaFoto::sole()->ruta_archivo);
        $this->subir('eliminar', ['uuid_local' => $labor->uuid_local, 'tabla' => 'actividades']);

        $this->assertSame([0, 0], [TransaccionFinanciera::count(), ActividadDiaria::count()]);
        Storage::disk('public')->assertMissing('evidencias/a.jpg');
    }

    public function test_no_se_puede_borrar_lo_de_otra_cuenta_ni_otras_tablas(): void
    {
        [, $ajena] = $this->cuenta();
        $gasto = TransaccionFinanciera::factory()->create(['campana_id' => $ajena->id, 'uuid_local' => fake()->uuid()]);

        $this->subir('eliminar', ['uuid_local' => $gasto->uuid_local, 'tabla' => 'transacciones'], aceptado: false);
        $this->subir('eliminar', ['uuid_local' => $this->campana->uuid_local, 'tabla' => 'campanas'], aceptado: false);
        $this->subir('eliminar', ['uuid_local' => $this->campana->uuid_local, 'tabla' => 'users'], aceptado: false);

        $this->assertNotNull($gasto->fresh());
        $this->assertNotNull($this->campana->fresh());
    }

    public function test_borrar_exige_sesion(): void
    {
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/sync/eliminar', ['registros' => [['uuid_local' => 'x', 'tabla' => 'transacciones']]])->assertUnauthorized();
    }
}
