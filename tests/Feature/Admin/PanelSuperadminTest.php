<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\UserResource;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Filament\Resources\UserResource\Pages\ViewUser;
use App\Filament\Resources\UserResource\RelationManagers\AuditoriaRelationManager;
use App\Models\AdminAuditoria;
use App\Models\Campana;
use App\Models\Dispositivo;
use App\Models\SyncRechazo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PanelSuperadminTest extends TestCase
{
    use RefreshDatabase;

    private function superadmin(): User
    {
        $admin = User::factory()->premium()->create();
        $admin->forceFill(['tenant_id' => $admin->id, 'es_superadmin' => true])->save();

        return $admin;
    }

    private function agricultor(array $extra = []): User
    {
        $user = User::factory()->create($extra);
        $user->update(['tenant_id' => $user->id]);

        return $user;
    }

    private function gasto(int $campanaId): array
    {
        return [
            'uuid_local' => fake()->uuid(),
            'campana_id' => $campanaId,
            'tipo' => 'gasto',
            'categoria' => 'Insumos',
            'monto' => 120,
            'descripcion' => 'Abono',
            'fecha' => '2026-11-01T08:00:00',
            'estado_pago' => 'pagado',
        ];
    }

    // ---------- Acceso al panel ----------

    public function test_superadmin_entra_al_panel(): void
    {
        $this->actingAs($this->superadmin())->get('/admin')->assertOk();
        $this->actingAs($this->superadmin())->get('/admin/clientes')->assertOk();
        $this->get('/admin/auditoria')->assertOk();
        $this->get('/admin/dispositivos')->assertOk();
        $this->get('/admin/sync-rechazos')->assertOk();
    }

    public function test_el_inicio_muestra_saludo_indicadores_y_graficos(): void
    {
        $this->actingAs($this->superadmin());
        $user = $this->agricultor();
        Campana::factory()->create(['user_id' => $user->id, 'tenant_id' => $user->id, 'extension' => 3, 'tipo_extension' => 'hectarea', 'estado' => 'activa']);
        SyncRechazo::create(['user_id' => $user->id, 'tipo' => 'syncCampanas', 'error' => 'x']);

        $this->get('/admin')->assertOk()->assertSee('AgroControl')->assertSee('Modo privacidad');

        Livewire::test(\App\Filament\Widgets\Bienvenida::class)
            ->assertOk()
            ->assertSee('3.0 ha gestionadas')
            ->assertSee('1 rechazo de sincronización en 24 h');

        Livewire::test(\App\Filament\Widgets\IndicadoresClave::class)
            ->assertOk()
            ->assertSee('Rechazos en 24 h')
            ->assertSee('Revisar en Salud técnica');

        Livewire::test(\App\Filament\Widgets\AltasClientesChart::class)->assertOk();
        Livewire::test(\App\Filament\Widgets\RechazosChart::class)->assertOk();
    }

    public function test_series_por_dia_cuentan_en_hora_de_peru(): void
    {
        // 03:00 UTC del día 25 todavía es el día 24 en Lima (UTC-5).
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-25 12:00:00', 'UTC'));
        SyncRechazo::create(['user_id' => $this->agricultor()->id, 'tipo' => 'x', 'error' => 'x'])
            ->forceFill(['created_at' => '2026-11-25 03:00:00'])->save();

        $serie = \App\Filament\Support\Metricas::porDia(SyncRechazo::query(), 'created_at', 3);

        $this->assertSame(['2026-11-23' => 0, '2026-11-24' => 1, '2026-11-25' => 0], $serie);
    }

    public function test_clientes_que_requieren_atencion(): void
    {
        $this->actingAs($this->superadmin());

        $suspendido = $this->agricultor();
        $suspendido->forceFill(['suspendido_en' => now(), 'motivo_suspension' => 'x'])->save();

        $vencido = $this->agricultor(['plan_suscripcion' => 'premium', 'fecha_fin_suscripcion' => now()->subDay()]);

        $conRechazos = $this->agricultor();
        SyncRechazo::create(['user_id' => $conRechazos->id, 'tipo' => 'syncCampanas', 'error' => 'x']);

        $inactivo = $this->agricultor();
        Dispositivo::create(['user_id' => $inactivo->id, 'ultimo_contacto' => now()->subDays(10)]);

        $sano = $this->agricultor(['plan_suscripcion' => 'gratuito']);
        Dispositivo::create(['user_id' => $sano->id, 'ultimo_contacto' => now()]);

        Livewire::test(\App\Filament\Widgets\ClientesQueRequierenAtencion::class)
            ->set('tableRecordsPerPage', 25)
            ->assertCanSeeTableRecords([$suspendido, $vencido, $conRechazos, $inactivo])
            ->assertCanNotSeeTableRecords([$sano])
            ->assertSee('Suspendido')
            ->assertSee('Plan vencido')
            ->assertSee('1 rechazos en 24 h')
            ->assertSee('Sin sincronizar +7 días');
    }

    public function test_premium_por_vencer(): void
    {
        $this->actingAs($this->superadmin());
        $pronto = $this->agricultor(['plan_suscripcion' => 'premium', 'fecha_fin_suscripcion' => now()->addDays(5)]);
        $lejos = $this->agricultor(['plan_suscripcion' => 'premium', 'fecha_fin_suscripcion' => now()->addDays(60)]);

        Livewire::test(\App\Filament\Widgets\PlanesPorVencer::class)
            ->assertCanSeeTableRecords([$pronto])
            ->assertCanNotSeeTableRecords([$lejos]);
    }

    // ---------- Ficha del cliente ----------

    public function test_ficha_del_cliente_con_cifras_y_sin_montos(): void
    {
        $admin = $this->superadmin();
        $user = $this->agricultor(['plan_suscripcion' => 'gratuito']);
        $campana = Campana::factory()->create(['user_id' => $user->id, 'tenant_id' => $user->id, 'extension' => 4, 'tipo_extension' => 'hectarea']);
        \App\Models\TransaccionFinanciera::factory()->create(['campana_id' => $campana->id, 'monto' => 98765.43]);

        $this->actingAs($admin)
            ->get(UserResource::getUrl('view', ['record' => $user]))
            ->assertOk()
            ->assertSee($user->email)
            ->assertSee('Uso de la app')
            ->assertSee('4.00 ha')
            ->assertDontSee('98765')
            ->assertDontSee('98,765');
    }

    public function test_la_ficha_conserva_las_cifras_tras_abrir_una_accion(): void
    {
        $this->actingAs($this->superadmin());
        $user = $this->agricultor();
        Campana::factory()->create(['user_id' => $user->id, 'tenant_id' => $user->id, 'extension' => 4, 'tipo_extension' => 'hectarea']);

        Livewire::test(ViewUser::class, ['record' => $user->getKey()])
            ->assertSee('4.00 ha')
            ->mountAction('cambiarPlan')
            ->assertSee('4.00 ha')
            ->callMountedAction()
            ->assertSee('4.00 ha');
    }

    public function test_acciones_desde_la_ficha_quedan_en_la_auditoria(): void
    {
        $admin = $this->superadmin();
        $user = $this->agricultor(['plan_suscripcion' => 'gratuito']);
        $this->actingAs($admin);

        Livewire::test(ViewUser::class, ['record' => $user->getKey()])
            ->assertActionVisible('suspender')
            ->assertActionHidden('reactivar')
            ->callAction('cambiarPlan', data: ['plan' => 'premium', 'fecha_fin_suscripcion' => now()->addYear()->toDateString()])
            ->assertHasNoActionErrors()
            ->callAction('suspender', data: ['motivo' => 'Pruebas'])
            ->assertHasNoActionErrors()
            ->assertActionHidden('suspender')
            ->assertActionVisible('reactivar');

        $this->assertSame('premium', $user->fresh()->plan_suscripcion);
        $this->assertTrue($user->fresh()->estaSuspendido());
        $this->assertSame(['cambiar_plan', 'suspender'], AdminAuditoria::orderBy('id')->pluck('accion')->all());

        Livewire::test(AuditoriaRelationManager::class, ['ownerRecord' => $user, 'pageClass' => ViewUser::class])
            ->assertOk()
            ->assertSee('Gratuito → Premium')
            ->assertSee('Pruebas');
    }

    public function test_pestanas_del_listado_filtran_por_plan_y_estado(): void
    {
        $this->actingAs($this->superadmin());
        $premium = $this->agricultor(['plan_suscripcion' => 'premium']);
        $gratis = $this->agricultor(['plan_suscripcion' => 'gratuito']);
        $gratis->forceFill(['suspendido_en' => now()])->save();

        Livewire::test(ListUsers::class)
            ->set('activeTab', 'premium')
            ->assertCanSeeTableRecords([$premium])
            ->assertCanNotSeeTableRecords([$gratis])
            ->set('activeTab', 'suspendidos')
            ->assertCanSeeTableRecords([$gratis])
            ->assertCanNotSeeTableRecords([$premium]);
    }

    public function test_busqueda_global_encuentra_clientes(): void
    {
        $this->actingAs($this->superadmin());
        $user = $this->agricultor(['email' => 'rosa.quispe@majes.pe']);

        $resultados = UserResource::getGlobalSearchResults('rosa.quispe');

        $this->assertCount(1, $resultados);
        $this->assertSame(UserResource::getUrl('view', ['record' => $user]), $resultados->first()->url);
    }

    public function test_el_panel_esta_en_espanol_y_la_api_no_cambia(): void
    {
        $this->actingAs($this->superadmin())->get('/admin/clientes')->assertOk()->assertSee('Buscar');

        $this->actingAs($this->agricultor(), 'sanctum')->getJson('/api/v1/auth/me')->assertOk();
        $this->assertSame(config('app.locale'), app()->getLocale());
    }

    public function test_usuario_normal_recibe_403_en_el_panel(): void
    {
        $this->actingAs($this->agricultor())->get('/admin')->assertForbidden();
        $this->get('/admin/clientes')->assertForbidden();
    }

    public function test_invitado_es_enviado_al_login_del_panel(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_superadmin_suspendido_no_entra_al_panel(): void
    {
        $admin = $this->superadmin();
        $admin->forceFill(['suspendido_en' => now()])->save();

        $this->actingAs($admin)->get('/admin')->assertForbidden();
    }

    public function test_es_superadmin_no_se_puede_asignar_desde_el_registro(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'nombre_completo' => 'Pícaro',
            'correo_electronico' => 'picaro@test.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'es_superadmin' => true,
        ]);

        $this->assertFalse((bool) User::where('email', 'picaro@test.com')->value('es_superadmin'));
    }

    // ---------- Suspensión ----------

    public function test_usuario_suspendido_no_puede_iniciar_sesion(): void
    {
        $user = $this->agricultor(['email' => 'suspendido@test.com', 'password' => bcrypt('password123')]);
        $user->forceFill(['suspendido_en' => now()])->save();

        $this->postJson('/api/v1/auth/login', [
            'correo_electronico' => 'suspendido@test.com',
            'password' => 'password123',
        ])->assertForbidden()
            ->assertJsonPath('cuenta_suspendida', true)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'suspendida'));

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_usuario_suspendido_no_puede_sincronizar(): void
    {
        $user = $this->agricultor();
        $campana = Campana::factory()->create(['user_id' => $user->id, 'tenant_id' => $user->id]);
        $user->forceFill(['suspendido_en' => now()])->save();

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/sync/transacciones', [
            'registros' => [$this->gasto($campana->id)],
        ])->assertForbidden()->assertJsonPath('cuenta_suspendida', true);

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/sync/pull')->assertForbidden();
        $this->assertDatabaseMissing('transacciones_financieras', ['campana_id' => $campana->id]);
    }

    public function test_suspender_y_reactivar_desde_el_panel_queda_en_la_auditoria(): void
    {
        $admin = $this->superadmin();
        $user = $this->agricultor();

        $this->actingAs($admin);

        Livewire::test(ListUsers::class)
            ->callTableAction('suspender', $user, data: ['motivo' => 'Falta de pago'])
            ->assertHasNoTableActionErrors();

        $this->assertNotNull($user->fresh()->suspendido_en);
        $this->assertDatabaseHas('admin_auditoria', [
            'admin_id' => $admin->id,
            'accion' => 'suspender',
            'usuario_afectado_id' => $user->id,
            'motivo' => 'Falta de pago',
        ]);

        Livewire::test(ListUsers::class)
            ->callTableAction('reactivar', $user->fresh(), data: ['motivo' => 'Pagó'])
            ->assertHasNoTableActionErrors();

        $this->assertNull($user->fresh()->suspendido_en);
        $this->assertDatabaseHas('admin_auditoria', ['accion' => 'reactivar', 'usuario_afectado_id' => $user->id]);
    }

    public function test_el_superadmin_no_puede_suspenderse_a_si_mismo(): void
    {
        $admin = $this->superadmin();
        $this->actingAs($admin);

        Livewire::test(ListUsers::class)->assertTableActionHidden('suspender', $admin);
    }

    // ---------- Plan ----------

    public function test_cambiar_plan_queda_en_la_auditoria(): void
    {
        $admin = $this->superadmin();
        $user = $this->agricultor(['plan_suscripcion' => 'gratuito']);
        $vence = now()->addMonth()->toDateString();

        $this->actingAs($admin);

        Livewire::test(ListUsers::class)
            ->callTableAction('cambiarPlan', $user, data: [
                'plan' => 'premium',
                'fecha_fin_suscripcion' => $vence,
                'motivo' => 'Pago por Yape',
            ])
            ->assertHasNoTableActionErrors();

        $user->refresh();
        $this->assertSame('premium', $user->plan_suscripcion);
        $this->assertSame($vence, $user->fecha_fin_suscripcion->toDateString());

        $registro = AdminAuditoria::where('accion', 'cambiar_plan')->sole();
        $this->assertSame($admin->id, $registro->admin_id);
        $this->assertSame($user->id, $registro->usuario_afectado_id);
        $this->assertSame('Pago por Yape', $registro->motivo);
        $this->assertSame('gratuito', $registro->detalle['antes']['plan']);
        $this->assertSame('premium', $registro->detalle['despues']['plan']);
    }

    public function test_premium_exige_fecha_de_vencimiento(): void
    {
        $this->actingAs($this->superadmin());
        $user = $this->agricultor(['plan_suscripcion' => 'gratuito']);

        Livewire::test(ListUsers::class)
            ->callTableAction('cambiarPlan', $user, data: ['plan' => 'premium', 'fecha_fin_suscripcion' => null])
            ->assertHasTableActionErrors(['fecha_fin_suscripcion' => 'required']);

        $this->assertSame('gratuito', $user->fresh()->plan_suscripcion);
        $this->assertSame(0, AdminAuditoria::count());
    }

    // ---------- Salud de sincronización ----------

    public function test_cada_llamada_a_sync_registra_el_dispositivo_y_su_version(): void
    {
        $user = $this->agricultor();

        $this->actingAs($user, 'sanctum')
            ->withHeader('X-App-Version', '1.4.2')
            ->getJson('/api/v1/sync/pull')
            ->assertOk();

        $dispositivo = Dispositivo::sole();
        $this->assertSame($user->id, $dispositivo->user_id);
        $this->assertSame('1.4.2', $dispositivo->version_app);
        $this->assertNotNull($dispositivo->ultimo_contacto);

        // Una segunda llamada con la misma versión actualiza, no duplica.
        $this->withHeader('X-App-Version', '1.4.2')->getJson('/api/v1/sync/pull')->assertOk();
        $this->assertSame(1, Dispositivo::count());

        // Las rutas que no son de sync no registran nada.
        $this->getJson('/api/v1/auth/me')->assertOk();
        $this->assertSame(1, Dispositivo::count());
    }

    public function test_los_registros_rechazados_quedan_en_sync_rechazos_sin_montos(): void
    {
        $yo = $this->agricultor();
        $otro = $this->agricultor();
        $ajena = Campana::factory()->create(['user_id' => $otro->id, 'tenant_id' => $otro->id]);

        $this->actingAs($yo, 'sanctum')->postJson('/api/v1/sync/transacciones', [
            'registros' => [$this->gasto($ajena->id)],
        ])->assertOk()->assertJsonCount(1, 'data.rechazados');

        $rechazo = SyncRechazo::sole();
        $this->assertSame($yo->id, $rechazo->user_id);
        $this->assertSame('syncTransacciones', $rechazo->tipo);
        $this->assertStringNotContainsString('120', $rechazo->error);
    }

    public function test_el_listado_muestra_cifras_agregadas_sin_tenant_scope(): void
    {
        $admin = $this->superadmin();
        $user = $this->agricultor();
        Campana::factory()->create(['user_id' => $user->id, 'tenant_id' => $user->id, 'extension' => 2, 'tipo_extension' => 'hectarea']);
        Campana::factory()->create(['user_id' => $user->id, 'tenant_id' => $user->id, 'extension' => 10, 'tipo_extension' => 'topo']);
        SyncRechazo::create(['user_id' => $user->id, 'tipo' => 'syncCampanas', 'error' => 'x']);

        $this->actingAs($admin);

        $fila = \App\Filament\Resources\UserResource::getEloquentQuery()->find($user->id);
        $this->assertSame(2, (int) $fila->campanas_total);
        $this->assertEqualsWithDelta(2 + 10 * 0.3496, (float) $fila->hectareas_total, 0.001);
        $this->assertSame(1, (int) $fila->rechazos_24h);

        Livewire::test(ListUsers::class)
            ->assertCanSeeTableRecords([$user])
            ->searchTable($user->email)
            ->assertCanSeeTableRecords([$user])
            ->assertCanNotSeeTableRecords([$admin]);

        // Las columnas calculadas se pueden ordenar.
        Livewire::test(ListUsers::class)
            ->sortTable('campanas_total', 'desc')
            ->assertCanSeeTableRecords([$user, $admin], inOrder: true)
            ->sortTable('ultima_sincronizacion')
            ->sortTable('hectareas_total')
            ->sortTable('rechazos_24h')
            ->assertOk();
    }
}
