<?php

namespace App\Services;

use App\Models\ActividadDiaria;
use App\Models\Campana;
use App\Models\CosechaEnvio;
use App\Models\EvidenciaFoto;
use App\Models\SyncRechazo;
use App\Models\TransaccionFinanciera;
use App\Repositories\Contracts\ActividadRepositoryInterface;
use App\Repositories\Contracts\CampanaRepositoryInterface;
use App\Repositories\Contracts\CosechaEnvioRepositoryInterface;
use App\Repositories\Contracts\EvidenciaRepositoryInterface;
use App\Repositories\Contracts\TransaccionRepositoryInterface;
use App\Services\CosechaEnvioService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class SyncService
{
    public function __construct(
        protected CampanaRepositoryInterface $campanaRepo,
        protected ActividadRepositoryInterface $actividadRepo,
        protected TransaccionRepositoryInterface $transaccionRepo,
        protected CosechaEnvioRepositoryInterface $cosechaRepo,
        protected EvidenciaRepositoryInterface $evidenciaRepo,
        protected CosechaEnvioService $cosechaEnvioService,
    ) {}

    public function syncCampanas(int $userId, array $registros): array
    {
        $confirmados = [];
        $rechazados = [];

        foreach ($registros as $registro) {
            try {
                DB::beginTransaction();

                $data = [
                    'user_id' => $userId,
                    'tenant_id' => auth()->user()->tenant_id,
                    'nombre' => $registro['nombre'],
                    'cultivo' => $registro['cultivo'] ?? null,
                    'extension' => $registro['extension'] ?? null,
                    'tipo_extension' => $registro['tipo_extension'] ?? 'hectarea',
                    'latitud' => $registro['latitud'] ?? null,
                    'longitud' => $registro['longitud'] ?? null,
                    'estado' => $registro['estado'] ?? 'activa',
                    'fecha_inicio' => $registro['fecha_inicio'] ?? now()->toDateString(),
                    'fecha_cierre' => $registro['fecha_cierre'] ?? null,
                    'is_synced' => true,
                ];

                $campana = $this->campanaRepo->findOrCreateByUuid($registro['uuid_local'], $data);

                DB::commit();

                $confirmados[] = [
                    'uuid_local' => $registro['uuid_local'],
                    'id_remoto' => $campana->id,
                ];
            } catch (\Throwable $e) {
                DB::rollBack();
                $rechazados[] = [
                    'uuid_local' => $registro['uuid_local'],
                    'error' => self::mensajeParaLaApp($e),
                ];
                $this->registrarRechazo($userId, __FUNCTION__, $registro['uuid_local'] ?? null, $e);
            }
        }

        return compact('confirmados', 'rechazados');
    }

    public function syncActividades(int $userId, array $registros): array
    {
        $confirmados = [];
        $rechazados = [];

        foreach ($registros as $registro) {
            try {
                DB::beginTransaction();

                $data = [
                    'campana_id' => $this->campanaDelUsuario($registro),
                    'descripcion' => $registro['descripcion'],
                    'fecha' => $registro['fecha'],
                    'is_synced' => true,
                ];

                $this->asegurarUuidDelUsuario(ActividadDiaria::class, $registro['uuid_local']);
                $actividad = $this->actividadRepo->findOrCreateByUuid($registro['uuid_local'], $data);

                DB::commit();

                $confirmados[] = [
                    'uuid_local' => $registro['uuid_local'],
                    'id_remoto' => $actividad->id,
                ];
            } catch (\Throwable $e) {
                DB::rollBack();
                $rechazados[] = [
                    'uuid_local' => $registro['uuid_local'],
                    'error' => self::mensajeParaLaApp($e),
                ];
                $this->registrarRechazo($userId, __FUNCTION__, $registro['uuid_local'] ?? null, $e);
            }
        }

        return compact('confirmados', 'rechazados');
    }

    public function syncTransacciones(int $userId, array $registros): array
    {
        $confirmados = [];
        $rechazados = [];

        foreach ($registros as $registro) {
            try {
                DB::beginTransaction();

                self::exigirNoNegativos($registro, ['monto']);
                $tipo = self::normalizarTipo($registro['tipo']);
                $data = [
                    'campana_id' => $this->campanaDelUsuario($registro),
                    'tipo' => $tipo,
                    'categoria' => $registro['categoria'] ?? null,
                    'etapa' => $registro['etapa'] ?? null,
                    'monto' => $registro['monto'],
                    'descripcion' => $registro['descripcion'] ?? null,
                    'fecha' => $registro['fecha'],
                    'estado_pago' => self::normalizarEstadoPago($registro['estado_pago'] ?? null, $tipo),
                    'is_synced' => true,
                ];

                $this->asegurarUuidDelUsuario(TransaccionFinanciera::class, $registro['uuid_local']);
                $transaccion = $this->transaccionRepo->findOrCreateByUuid($registro['uuid_local'], $data);

                DB::commit();

                $confirmados[] = [
                    'uuid_local' => $registro['uuid_local'],
                    'id_remoto' => $transaccion->id,
                ];
            } catch (\Throwable $e) {
                DB::rollBack();
                $rechazados[] = [
                    'uuid_local' => $registro['uuid_local'],
                    'error' => self::mensajeParaLaApp($e),
                ];
                $this->registrarRechazo($userId, __FUNCTION__, $registro['uuid_local'] ?? null, $e);
            }
        }

        return compact('confirmados', 'rechazados');
    }

    /** El neto de una venta sí puede ser negativo (pérdida); lo que se escribe a mano, no. */
    private static function exigirNoNegativos(array $datos, array $campos): void
    {
        foreach ($campos as $campo) {
            $valor = $datos[$campo] ?? null;
            if ($valor !== null && (! is_numeric($valor) || $valor < 0)) {
                throw new \Exception("El dato \"{$campo}\" no es válido.");
            }
        }
    }

    /** Los errores internos (SQL, código) no salen del servidor: solo los mensajes escritos por nosotros. */
    private static function mensajeParaLaApp(\Throwable $e): string
    {
        if ($e instanceof HttpResponseException) {
            return $e->getResponse()->getData(true)['message'] ?? 'No se pudo guardar el registro.';
        }

        return get_class($e) === \Exception::class
            ? $e->getMessage()
            : 'El registro tiene datos incompletos o no válidos.';
    }

    /** La app guarda los egresos como "gasto". */
    private static function normalizarTipo(string $tipo): string
    {
        return $tipo === 'gasto' ? 'egreso' : $tipo;
    }

    /**
     * Estados válidos: pagado, por_cobrar (nos deben) y por_pagar (debemos).
     * La app usa "pendiente" para ambos casos según el tipo.
     */
    private static function normalizarEstadoPago(?string $estado, string $tipo): string
    {
        return match ($estado) {
            null, 'pagado' => 'pagado',
            'pendiente', 'debe' => $tipo === 'egreso' ? 'por_pagar' : 'por_cobrar',
            default => $estado,
        };
    }

    public function syncCosechas(int $userId, array $registros): array
    {
        $confirmados = [];
        $rechazados = [];

        foreach ($registros as $registro) {
            try {
                DB::beginTransaction();

                $data = [
                    'campana_id' => $this->campanaDelUsuario($registro),
                    'tipo_venta' => $registro['tipo_venta'],
                    'modo_cosecha' => $registro['modo_cosecha'] ?? null,
                    'tipo_calculo_venta' => $registro['tipo_calculo_venta'] ?? null,
                    'unidad_empaque' => $registro['unidad_empaque'] ?? null,
                    'total_bultos' => $registro['total_bultos'] ?? null,
                    'peso_total_kg' => $registro['peso_total_kg'] ?? null,
                    'cantidad_unidades' => $registro['cantidad_unidades'],
                    'conductor' => $registro['conductor'] ?? null,
                    'mercado_destino' => $registro['mercado_destino'] ?? null,
                    'estado' => self::normalizarEstadoEnvio($registro['estado'] ?? null),
                    'precio_unitario' => $registro['precio_unitario'] ?? null,
                    'descuentos_logistica' => $registro['descuentos_logistica'] ?? null,
                    'monto_neto_final' => $registro['monto_neto_final'] ?? null,
                    'fecha_envio' => $registro['fecha_envio'],
                    'fecha_liquidacion' => $registro['fecha_liquidacion'] ?? null,
                    'fecha_salida' => $registro['fecha_salida'] ?? null,
                    'fecha_recepcion' => $registro['fecha_recepcion'] ?? null,
                    'fecha_cobro' => $registro['fecha_cobro'] ?? null,
                    'cobrado' => (bool) ($registro['cobrado'] ?? true),
                    'is_synced' => true,
                ];

                self::exigirNoNegativos($registro, ['total_bultos', 'peso_total_kg', 'cantidad_unidades', 'precio_unitario', 'descuentos_logistica']);
                foreach ($registro['detalles'] ?? [] as $detalle) {
                    self::exigirNoNegativos($detalle, ['cantidad_bultos', 'peso_promedio_bulto_kg', 'peso_kg', 'precio_venta']);
                }

                $this->asegurarUuidDelUsuario(CosechaEnvio::class, $registro['uuid_local']);
                $cosecha = $this->cosechaRepo->findOrCreateByUuid($registro['uuid_local'], $data);

                // Una lista vacía también cuenta: el agricultor quitó todo el detalle.
                if (is_array($registro['detalles'] ?? null)) {
                    $this->cosechaRepo->syncDetalles($cosecha, $registro['detalles']);
                }
                $this->actualizarIngresoDelEnvio($cosecha);

                DB::commit();

                $confirmados[] = [
                    'uuid_local' => $registro['uuid_local'],
                    'id_remoto' => $cosecha->id,
                ];
            } catch (\Throwable $e) {
                DB::rollBack();
                $rechazados[] = [
                    'uuid_local' => $registro['uuid_local'],
                    'error' => self::mensajeParaLaApp($e),
                ];
                $this->registrarRechazo($userId, __FUNCTION__, $registro['uuid_local'] ?? null, $e);
            }
        }

        return compact('confirmados', 'rechazados');
    }

    /** La app llama "pendiente" y "entregado" a los estados del envío. */
    private static function normalizarEstadoEnvio(?string $estado): string
    {
        return match ($estado) {
            null, 'pendiente' => 'pendiente_de_liquidacion',
            'entregado' => 'liquidado',
            default => $estado,
        };
    }

    /** El ingreso automático de la venta sigue siempre a su envío: mismo monto, fecha y cobro. */
    private function actualizarIngresoDelEnvio(CosechaEnvio $envio): void
    {
        if ($envio->estado !== 'liquidado') {
            TransaccionFinanciera::where('cosecha_envio_id', $envio->id)->delete();

            return;
        }

        TransaccionFinanciera::updateOrCreate(['cosecha_envio_id' => $envio->id], [
            'campana_id' => $envio->campana_id,
            'tipo' => 'ingreso',
            'monto' => $envio->monto_neto_final ?? 0,
            'descripcion' => $envio->tipo_venta === 'parcela' ? 'Venta directa en parcela' : "Liquidación envío a {$envio->mercado_destino}",
            'fecha' => $envio->fecha_liquidacion ?? $envio->fecha_envio,
            'estado_pago' => $envio->cobrado ? 'pagado' : 'por_cobrar',
            'is_synced' => false,
        ]);
    }

    /**
     * Borra lo que el agricultor borró en su teléfono, con sus fotos. Si el registro
     * no existe (nunca subió o ya se borró) también se confirma: el resultado es el mismo.
     */
    public function eliminar(int $userId, array $registros): array
    {
        $confirmados = [];
        $rechazados = [];

        foreach ($registros as $registro) {
            try {
                [$modelo, $relacion] = match ($registro['tabla'] ?? null) {
                    'actividades' => [ActividadDiaria::class, 'actividad'],
                    'transacciones' => [TransaccionFinanciera::class, 'transaccion'],
                    default => throw new \Exception('Este tipo de registro no se puede borrar.'),
                };

                $fotos = DB::transaction(function () use ($modelo, $relacion, $registro) {
                    $this->asegurarUuidDelUsuario($modelo, $registro['uuid_local']);
                    $fila = $modelo::where('uuid_local', $registro['uuid_local'])->first();
                    if ($fila === null) {
                        return [];
                    }
                    $evidencias = EvidenciaFoto::where('relacion_tipo', $relacion)->where('relacion_id', $fila->id);
                    $rutas = $evidencias->pluck('ruta_archivo')->all();
                    $evidencias->delete();
                    $fila->delete();

                    return $rutas;
                });
                Storage::disk('public')->delete($fotos);

                $confirmados[] = ['uuid_local' => $registro['uuid_local'], 'id_remoto' => null];
            } catch (\Throwable $e) {
                $rechazados[] = [
                    'uuid_local' => $registro['uuid_local'],
                    'error' => self::mensajeParaLaApp($e),
                ];
                $this->registrarRechazo($userId, __FUNCTION__, $registro['uuid_local'] ?? null, $e);
            }
        }

        return compact('confirmados', 'rechazados');
    }

    public function uploadEvidencia(int $userId, $archivo, ?string $uuidLocal, int $relacionId, string $relacionTipo): array
    {
        EvidenciaService::asegurarRelacionDelUsuario($relacionId, $relacionTipo);

        $fechaDir = now()->format('Y/m/d');
        $path = $archivo->store("evidencias/{$fechaDir}", 'public');

        $evidencia = $this->evidenciaRepo->create([
            'relacion_id' => $relacionId,
            'relacion_tipo' => $relacionTipo,
            'ruta_archivo' => $path,
            'uuid_local' => $uuidLocal,
            'is_synced' => true,
        ]);

        return [
            'id' => $evidencia->id,
            'uuid_local' => $uuidLocal,
            'ruta' => $path,
            'url' => Storage::url($path),
        ];
    }

    /**
     * Campaña del registro, buscada por su uuid (lo que conoce el teléfono) o por id.
     * El scope de tenant de Campana descarta las de otros usuarios.
     */
    private function campanaDelUsuario(array $registro): int
    {
        $campana = !empty($registro['campana_uuid'])
            ? Campana::where('uuid_local', $registro['campana_uuid'])->first()
            : Campana::find($registro['campana_id'] ?? null);

        if ($campana === null) {
            throw new \Exception('Campaña no encontrada.');
        }

        return $campana->id;
    }

    /**
     * Si el uuid ya existe, el registro debe ser de una campaña del usuario;
     * si no, otro usuario podría pisarlo o pasarlo a su campaña.
     */
    private function asegurarUuidDelUsuario(string $modelo, string $uuid): void
    {
        $existente = $modelo::where('uuid_local', $uuid)->first();
        if ($existente !== null && Campana::find($existente->campana_id) === null) {
            throw new \Exception('Registro no encontrado.');
        }
    }

    public function liquidarCosechas(int $userId, array $registros): array
    {
        $confirmados = [];
        $rechazados = [];

        $tenantId = auth()->user()->tenant_id;

        foreach ($registros as $registro) {
            try {
                DB::beginTransaction();

                self::exigirNoNegativos($registro, ['precio_unitario', 'descuentos_logistica', 'bruto_total']);
                foreach ($registro['detalles'] ?? [] as $detalle) {
                    self::exigirNoNegativos($detalle, ['precio_venta']);
                }

                $envio = $this->cosechaRepo->findByUuid($registro['cosecha_uuid'] ?? null);

                if ($envio === null || $envio->campana?->tenant_id !== $tenantId) {
                    throw new \Exception('Envío no encontrado para líquidar.');
                }

                $this->cosechaEnvioService->liquidar($envio, [
                    'precio_unitario' => $registro['precio_unitario'] ?? null,
                    'descuentos_logistica' => $registro['descuentos_logistica'] ?? 0,
                    'fecha_liquidacion' => $registro['fecha_liquidacion'],
                    'detalles' => $registro['detalles'] ?? [],
                    'bruto_total' => $registro['bruto_total'] ?? null,
                ]);

                DB::commit();

                $confirmados[] = [
                    'uuid_local' => $registro['uuid_local'],
                    'id_remoto' => $envio->id,
                ];
            } catch (\Throwable $e) {
                DB::rollBack();
                $rechazados[] = [
                    'uuid_local' => $registro['uuid_local'],
                    'error' => self::mensajeParaLaApp($e),
                ];
                $this->registrarRechazo($userId, __FUNCTION__, $registro['uuid_local'] ?? null, $e);
            }
        }

        return compact('confirmados', 'rechazados');
    }

    /**
     * Guarda el rechazo para el panel de salud. Los errores de base de datos traen
     * el SQL con sus valores (montos), así que en ese caso solo se guarda el código.
     */
    private function registrarRechazo(int $userId, string $tipo, ?string $uuidLocal, \Throwable $e): void
    {
        try {
            $error = $e instanceof QueryException
                ? 'Error de base de datos (SQLSTATE ' . ($e->errorInfo[0] ?? $e->getCode()) . ')'
                : $e->getMessage();

            SyncRechazo::create([
                'user_id' => $userId,
                'tipo' => $tipo,
                'uuid_local' => $uuidLocal !== null ? mb_substr($uuidLocal, 0, 100) : null,
                'error' => mb_substr($error ?: get_class($e), 0, 500),
            ]);
        } catch (\Throwable) {
            // El registro de salud nunca debe romper la sincronización.
        }
    }

    public function pull(int $userId, $since): array
    {
        $tenantId = auth()->user()->tenant_id;

        return [
            'campanas' => $this->campanaRepo->getUpdatedAtSince($tenantId, $since),
            'actividades' => $this->actividadRepo->getUpdatedAtSince($tenantId, $since),
            'transacciones' => $this->transaccionRepo->getUpdatedAtSince($tenantId, $since),
            'cosechas_envios' => $this->cosechaRepo->getUpdatedAtSince($tenantId, $since),
            'cosecha_envio_detalles' => $this->cosechaRepo->getDetallesUpdatedAtSince($tenantId, $since),
            'since' => $since,
        ];
    }
}
