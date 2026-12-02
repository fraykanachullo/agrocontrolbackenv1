<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\PagoResource\Pages\ListPagos;
use App\Filament\Resources\PagoResource\Widgets\IngresosPorMesChart;
use App\Filament\Resources\PagoResource\Widgets\ResumenIngresos;
use App\Filament\Resources\PlanResource\Pages\CreatePlan;
use App\Filament\Resources\PlanResource\Pages\ListPlanes;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Filament\Resources\UserResource\Pages\ViewUser;
use App\Filament\Resources\UserResource\RelationManagers\PagosRelationManager;
use App\Models\AdminAuditoria;
use App\Models\Pago;
use App\Models\Plan;
use App\Models\User;
use App\Services\Admin\SuscripcionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CobrosYPlanesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Plan $mensual;

    private Plan $anual;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setTime(12, 0));

        $this->admin = User::factory()->premium()->create();
        $this->admin->forceFill(['tenant_id' => $this->admin->id, 'es_superadmin' => true])->save();

        $this->mensual = Plan::create(['nombre' => 'Premium mensual', 'nivel' => 'premium', 'precio' => 29.90, 'duracion_dias' => 30]);
        $this->anual = Plan::create(['nombre' => 'Premium anual', 'nivel' => 'premium', 'precio' => 249, 'duracion_dias' => 365]);
    }

    private function cliente(array $extra = []): User
    {
        $user = User::factory()->create(array_merge(['plan_suscripcion' => 'gratuito', 'fecha_fin_suscripcion' => null], $extra));
        $user->update(['tenant_id' => $user->id]);

        return $user;
    }

    private function servicio(): SuscripcionService
    {
        return app(SuscripcionService::class);
    }

    // ---------- Reglas del servicio ----------

    public function test_un_pago_activa_premium_desde_hoy(): void
    {
        $user = $this->cliente();

        $pago = $this->servicio()->registrarPago($this->admin, $user, $this->mensual, ['metodo' => 'yape', 'numero_operacion' => '111']);

        $user->refresh();
        $this->assertSame('premium', $user->plan_suscripcion);
        $this->assertTrue($user->fecha_fin_suscripcion->equalTo(now()->addDays(30)));
        $this->assertSame('29.90', (string) $pago->monto);
        $this->assertSame(Pago::CONFIRMADO, $pago->estado);

        $auditoria = AdminAuditoria::where('accion', 'registrar_pago')->sole();
        $this->assertSame($this->admin->id, $auditoria->admin_id);
        $this->assertSame('gratuito', $auditoria->detalle['antes']['plan']);
        $this->assertSame('premium', $auditoria->detalle['despues']['plan']);
    }

    public function test_una_renovacion_se_suma_al_premium_vigente(): void
    {
        $user = $this->cliente(['plan_suscripcion' => 'premium', 'fecha_fin_suscripcion' => now()->addDays(10)]);

        $pago = $this->servicio()->registrarPago($this->admin, $user, $this->mensual, ['metodo' => 'plin', 'numero_operacion' => '222']);

        $this->assertTrue($pago->periodo_desde->equalTo(now()->addDays(10)));
        $this->assertTrue($user->fresh()->fecha_fin_suscripcion->equalTo(now()->addDays(40)));
    }

    public function test_si_el_premium_ya_vencio_el_periodo_empieza_hoy(): void
    {
        $user = $this->cliente(['plan_suscripcion' => 'premium', 'fecha_fin_suscripcion' => now()->subDays(5)]);

        $this->servicio()->registrarPago($this->admin, $user, $this->mensual, ['metodo' => 'efectivo']);

        $this->assertTrue($user->fresh()->fecha_fin_suscripcion->equalTo(now()->addDays(30)));
    }

    public function test_no_se_puede_registrar_dos_veces_el_mismo_numero_de_operacion(): void
    {
        $this->servicio()->registrarPago($this->admin, $this->cliente(), $this->mensual, ['metodo' => 'yape', 'numero_operacion' => '999']);

        $this->expectException(ValidationException::class);
        $this->servicio()->registrarPago($this->admin, $this->cliente(), $this->mensual, ['metodo' => 'yape', 'numero_operacion' => ' 999 ']);
    }

    public function test_anular_un_pago_descuenta_su_periodo(): void
    {
        $user = $this->cliente();
        $primero = $this->servicio()->registrarPago($this->admin, $user, $this->mensual, ['metodo' => 'yape', 'numero_operacion' => '1']);
        $this->servicio()->registrarPago($this->admin, $user, $this->anual, ['metodo' => 'yape', 'numero_operacion' => '2']);
        $this->assertTrue($user->fresh()->fecha_fin_suscripcion->equalTo(now()->addDays(395)));

        $this->servicio()->anularPago($this->admin, $primero, 'Registrado por error');

        $user->refresh();
        $this->assertSame('premium', $user->plan_suscripcion);
        $this->assertTrue($user->fecha_fin_suscripcion->equalTo(now()->addDays(365)));
        $this->assertSame(Pago::ANULADO, $primero->fresh()->estado);
        $this->assertSame('Registrado por error', $primero->fresh()->motivo_anulacion);
        $this->assertDatabaseHas('admin_auditoria', ['accion' => 'anular_pago', 'usuario_afectado_id' => $user->id]);
    }

    public function test_anular_el_unico_pago_devuelve_al_plan_gratuito(): void
    {
        $user = $this->cliente();
        $pago = $this->servicio()->registrarPago($this->admin, $user, $this->mensual, ['metodo' => 'yape', 'numero_operacion' => '3']);

        $this->servicio()->anularPago($this->admin, $pago, 'Reembolso');

        $this->assertSame('gratuito', $user->fresh()->plan_suscripcion);
        $this->assertNull($user->fresh()->fecha_fin_suscripcion);

        $this->expectException(ValidationException::class);
        $this->servicio()->anularPago($this->admin, $pago->fresh(), 'Otra vez');
    }

    public function test_anular_un_pago_viejo_ya_consumido_no_toca_el_premium_vigente(): void
    {
        $user = $this->cliente();
        $hoy = now()->copy();

        // Pago A hace 120 días: se consumió, venció y el cliente pasó a gratuito.
        $this->travelTo($hoy->copy()->subDays(120));
        $viejo = $this->servicio()->registrarPago($this->admin, $user, $this->mensual, ['metodo' => 'yape', 'numero_operacion' => 'A']);
        $this->travelTo($hoy);
        $this->servicio()->vencerSuscripciones();
        $this->assertSame('gratuito', $user->fresh()->plan_suscripcion);

        // Pago B hoy: premium hasta dentro de 30 días.
        $this->servicio()->registrarPago($this->admin, $user->fresh(), $this->mensual, ['metodo' => 'yape', 'numero_operacion' => 'B']);
        $finAntes = $user->fresh()->fecha_fin_suscripcion;

        $this->servicio()->anularPago($this->admin, $viejo->fresh(), 'Error de registro');

        $user->refresh();
        $this->assertSame('premium', $user->plan_suscripcion);
        $this->assertTrue($user->fecha_fin_suscripcion->equalTo($finAntes));
        $this->assertSame(Pago::ANULADO, $viejo->fresh()->estado);
    }

    public function test_anular_la_primera_de_renovaciones_encadenadas_descuenta_solo_lo_no_consumido(): void
    {
        $user = $this->cliente();
        $hoy = now()->copy();

        // Pago 1 hace 10 días (30 días: quedan 20), pago 2 encadenado (hasta hoy + 50).
        $this->travelTo($hoy->copy()->subDays(10));
        $primero = $this->servicio()->registrarPago($this->admin, $user, $this->mensual, ['metodo' => 'yape', 'numero_operacion' => 'R1']);
        $this->servicio()->registrarPago($this->admin, $user, $this->mensual, ['metodo' => 'yape', 'numero_operacion' => 'R2']);
        $this->travelTo($hoy);
        $this->assertTrue($user->fresh()->fecha_fin_suscripcion->equalTo($hoy->copy()->addDays(50)));

        $this->servicio()->anularPago($this->admin, $primero->fresh(), 'Reembolso parcial');

        // Solo se quitan los 20 días que faltaban del primer pago.
        $this->assertTrue($user->fresh()->fecha_fin_suscripcion->equalTo($hoy->copy()->addDays(30)));
        $this->assertSame('premium', $user->fresh()->plan_suscripcion);
    }

    public function test_registrar_pago_actualiza_el_modelo_que_se_le_pasa(): void
    {
        $user = $this->cliente();

        $this->servicio()->registrarPago($this->admin, $user, $this->mensual, ['metodo' => 'yape', 'numero_operacion' => 'M1']);

        // Sin refresh(): el servicio trabaja sobre una copia bloqueada y sincroniza la original.
        $this->assertSame('premium', $user->plan_suscripcion);
        $this->assertTrue($user->fecha_fin_suscripcion->equalTo(now()->addDays(30)));
    }

    public function test_no_se_puede_borrar_una_cuenta_con_pagos(): void
    {
        $user = $this->cliente();
        $this->servicio()->registrarPago($this->admin, $user, $this->mensual, ['metodo' => 'yape', 'numero_operacion' => 'D1']);

        try {
            DB::transaction(fn () => $user->delete());
            $this->fail('Se borró una cuenta con pagos registrados.');
        } catch (\Illuminate\Database\QueryException) {
            // El historial de cobros se conserva.
        }

        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertSame(1, Pago::where('user_id', $user->id)->count());
    }

    public function test_el_seeder_de_usuarios_no_corre_en_produccion(): void
    {
        $this->app['env'] = 'production';

        app(\Database\Seeders\UserSeeder::class)->run();

        $this->assertDatabaseMissing('users', ['email' => 'admin@agrocontrol.com']);
        $this->assertDatabaseMissing('users', ['email' => 'agricultor@test.com']);
    }

    public function test_el_comando_diario_vence_los_premium_caducados(): void
    {
        $vencido = $this->cliente(['plan_suscripcion' => 'premium', 'fecha_fin_suscripcion' => now()->subHour()]);
        $vigente = $this->cliente(['plan_suscripcion' => 'premium', 'fecha_fin_suscripcion' => now()->addDay()]);
        $sinFecha = $this->cliente(['plan_suscripcion' => 'premium', 'fecha_fin_suscripcion' => null]);

        $this->artisan('suscripciones:vencer')->expectsOutput('1 suscripción vencida.')->assertSuccessful();

        $this->assertSame('gratuito', $vencido->fresh()->plan_suscripcion);
        $this->assertSame('premium', $vigente->fresh()->plan_suscripcion);
        $this->assertSame('premium', $sinFecha->fresh()->plan_suscripcion);

        $registro = AdminAuditoria::where('accion', 'vencimiento_automatico')->sole();
        $this->assertNull($registro->admin_id);
        $this->assertSame($vencido->id, $registro->usuario_afectado_id);

        // Un premium vencido ya no puede bajar reportes.
        $this->actingAs($vencido->fresh(), 'sanctum')->getJson('/api/v1/reportes/1/pdf')->assertForbidden();
    }

    public function test_la_tarea_esta_programada_cada_dia(): void
    {
        $eventos = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->filter(fn ($e) => str_contains($e->command ?? '', 'suscripciones:vencer'));

        $this->assertCount(1, $eventos);
        $this->assertSame('10 0 * * *', $eventos->first()->expression);
        $this->assertSame('America/Lima', $eventos->first()->timezone);
    }

    // ---------- Panel ----------

    public function test_las_paginas_de_cobros_cargan(): void
    {
        $this->servicio()->registrarPago($this->admin, $this->cliente(), $this->anual, ['metodo' => 'yape', 'numero_operacion' => '5']);

        $this->actingAs($this->admin);
        $this->get('/admin/pagos')->assertOk()->assertSee('Pagos e ingresos');
        $this->get('/admin/planes')->assertOk()->assertSee('Premium anual');
        $this->get('/admin/planes/crear')->assertOk();

        Livewire::test(ResumenIngresos::class)->assertOk()->assertSee('S/ 249.00')->assertSee('1 nuevos');
        Livewire::test(IngresosPorMesChart::class)->assertOk();
    }

    public function test_un_usuario_normal_no_entra_a_cobros(): void
    {
        $this->actingAs($this->cliente())->get('/admin/pagos')->assertForbidden();
        $this->get('/admin/planes')->assertForbidden();
    }

    public function test_registrar_pago_desde_el_listado_de_clientes(): void
    {
        $user = $this->cliente();
        $this->actingAs($this->admin);

        Livewire::test(ListUsers::class)
            ->callTableAction('registrarPago', $user, data: [
                'plan_id' => $this->anual->id,
                'monto' => '200.00',
                'metodo' => 'transferencia',
                'numero_operacion' => 'OP-778',
                'fecha_pago' => now()->toDateString(),
                'notas' => 'Descuento por pronto pago',
            ])
            ->assertHasNoTableActionErrors();

        $pago = Pago::sole();
        $this->assertSame('200.00', (string) $pago->monto);
        $this->assertSame('transferencia', $pago->metodo);
        $this->assertSame($this->admin->id, $pago->registrado_por);
        $this->assertSame('premium', $user->fresh()->plan_suscripcion);
    }

    public function test_el_formulario_rechaza_un_numero_de_operacion_repetido(): void
    {
        $user = $this->cliente();
        $this->servicio()->registrarPago($this->admin, $this->cliente(), $this->mensual, ['metodo' => 'yape', 'numero_operacion' => '4444']);
        $this->actingAs($this->admin);

        Livewire::test(ListUsers::class)
            ->callTableAction('registrarPago', $user, data: [
                'plan_id' => $this->mensual->id,
                'monto' => '29.90',
                'metodo' => 'yape',
                'numero_operacion' => '4444',
                'fecha_pago' => now()->toDateString(),
            ])
            ->assertHasTableActionErrors(['numero_operacion']);

        $this->assertSame(1, Pago::count());
        $this->assertSame('gratuito', $user->fresh()->plan_suscripcion);
    }

    public function test_registrar_pago_desde_pagos_eligiendo_al_cliente_con_comprobante(): void
    {
        Storage::fake('local');
        $user = $this->cliente(['email' => 'rosa@majes.pe']);
        $this->actingAs($this->admin);

        Livewire::test(ListPagos::class)
            ->callAction('registrarPago', data: [
                'user_id' => $user->id,
                'plan_id' => $this->mensual->id,
                'monto' => '29.90',
                'metodo' => 'yape',
                'numero_operacion' => '5566',
                'fecha_pago' => now()->toDateString(),
                'comprobante_path' => UploadedFile::fake()->image('yape.jpg'),
            ])
            ->assertHasNoActionErrors();

        $pago = Pago::sole();
        $this->assertSame($user->id, $pago->user_id);
        $this->assertNotNull($pago->comprobante_path);
        Storage::disk('local')->assertExists($pago->comprobante_path);

        // El comprobante solo lo ve un superadmin.
        $this->get(route('admin.comprobante', $pago))->assertOk();
        $this->actingAs($user)->get(route('admin.comprobante', $pago))->assertForbidden();
    }

    public function test_anular_desde_el_panel(): void
    {
        $user = $this->cliente();
        $pago = $this->servicio()->registrarPago($this->admin, $user, $this->mensual, ['metodo' => 'yape', 'numero_operacion' => '7']);
        $this->actingAs($this->admin);

        Livewire::test(ListPagos::class)
            ->callTableAction('anular', $pago, data: ['motivo' => 'Duplicado'])
            ->assertHasNoTableActionErrors()
            ->assertTableActionHidden('anular', $pago->fresh());

        $this->assertSame(Pago::ANULADO, $pago->fresh()->estado);
        $this->assertSame('gratuito', $user->fresh()->plan_suscripcion);
    }

    public function test_la_ficha_muestra_los_pagos_y_permite_cobrar(): void
    {
        $user = $this->cliente();
        $this->servicio()->registrarPago($this->admin, $user, $this->mensual, ['metodo' => 'yape', 'numero_operacion' => '8']);
        $this->actingAs($this->admin);

        Livewire::test(PagosRelationManager::class, ['ownerRecord' => $user, 'pageClass' => ViewUser::class])
            ->assertOk()
            ->assertSee('Premium mensual')
            ->assertSee('29.90');

        Livewire::test(ViewUser::class, ['record' => $user->getKey()])
            ->callAction('registrarPago', data: [
                'plan_id' => $this->anual->id,
                'monto' => '249.00',
                'metodo' => 'plin',
                'numero_operacion' => '9',
                'fecha_pago' => now()->toDateString(),
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(2, $user->pagos()->count());
        $this->assertSame(
            ['registrar_pago', 'registrar_pago'],
            AdminAuditoria::orderBy('id')->pluck('accion')->all()
        );
    }

    public function test_crear_y_desactivar_planes(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreatePlan::class)
            ->fillForm([
                'nombre' => 'Premium trimestral',
                'nivel' => 'premium',
                'precio' => '79.90',
                'duracion_dias' => 90,
                'activo' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $plan = Plan::where('nombre', 'Premium trimestral')->sole();
        $this->assertSame(90, $plan->duracion_dias);

        // Un plan con ventas no se borra: se desactiva y deja de ofrecerse.
        $this->servicio()->registrarPago($this->admin, $this->cliente(), $plan, ['metodo' => 'efectivo']);
        Livewire::test(ListPlanes::class)
            ->assertTableActionHidden('delete', $plan)
            ->assertTableActionVisible('delete', $this->anual);

        $plan->update(['activo' => false]);
        $this->assertFalse(Plan::activos()->whereKey($plan->id)->exists());
    }

    public function test_la_auditoria_muestra_los_pagos_de_forma_legible(): void
    {
        $user = $this->cliente();
        $this->servicio()->registrarPago($this->admin, $user, $this->anual, ['metodo' => 'yape', 'numero_operacion' => '10']);
        $this->actingAs($this->admin);

        $this->get('/admin/auditoria')
            ->assertOk()
            ->assertSee('Pago registrado')
            ->assertSee('Premium anual · S/ 249.00 · Yape');
    }
}
