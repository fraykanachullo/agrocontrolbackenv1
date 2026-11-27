<?php

namespace App\Services\Admin;

use App\Models\AdminAuditoria;
use App\Models\Pago;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cobros manuales y ciclo de vida de las suscripciones.
 * Cada operación deja su registro en admin_auditoria en la misma transacción.
 */
class SuscripcionService
{
    public const ACCION_REGISTRAR_PAGO = 'registrar_pago';
    public const ACCION_ANULAR_PAGO = 'anular_pago';
    public const ACCION_VENCIMIENTO = 'vencimiento_automatico';

    /**
     * Registra un pago y extiende la suscripción. Si el cliente ya tiene premium vigente,
     * el periodo nuevo empieza cuando termina el actual (las renovaciones se acumulan).
     *
     * @param  array{metodo:string, numero_operacion?:?string, fecha_pago?:?string, monto?:float|string|null, comprobante_path?:?string, notas?:?string}  $datos
     */
    public function registrarPago(?User $admin, User $usuario, Plan $plan, array $datos): Pago
    {
        $numero = isset($datos['numero_operacion']) ? trim((string) $datos['numero_operacion']) : '';
        $numero = $numero !== '' ? $numero : null;

        if (! array_key_exists($datos['metodo'] ?? '', Pago::METODOS)) {
            throw ValidationException::withMessages(['metodo' => 'Método de pago no válido.']);
        }

        if ($numero !== null && Pago::where('metodo', $datos['metodo'])->where('numero_operacion', $numero)->exists()) {
            throw ValidationException::withMessages([
                'numero_operacion' => 'Ese número de operación ya está registrado. Revisa que no sea un pago duplicado.',
            ]);
        }

        return DB::transaction(function () use ($admin, $usuario, $plan, $datos, $numero) {
            $ahora = now();
            $vigente = $usuario->plan_suscripcion === 'premium'
                && $usuario->fecha_fin_suscripcion !== null
                && $usuario->fecha_fin_suscripcion->isFuture();

            $desde = $vigente ? $usuario->fecha_fin_suscripcion->copy() : $ahora->copy();
            $hasta = $desde->copy()->addDays($plan->duracion_dias);

            $antes = $this->estadoPlan($usuario);

            $pago = Pago::create([
                'user_id' => $usuario->id,
                'plan_id' => $plan->id,
                'monto' => $datos['monto'] ?? $plan->precio,
                'moneda' => 'PEN',
                'metodo' => $datos['metodo'],
                'numero_operacion' => $numero,
                'fecha_pago' => $datos['fecha_pago'] ?? $ahora->toDateString(),
                'periodo_desde' => $desde,
                'periodo_hasta' => $hasta,
                'comprobante_path' => $datos['comprobante_path'] ?? null,
                'notas' => $datos['notas'] ?? null,
                'estado' => Pago::CONFIRMADO,
                'registrado_por' => $admin?->id,
            ]);

            $usuario->forceFill([
                'plan_suscripcion' => $plan->nivel,
                'fecha_inicio_suscripcion' => $vigente ? $usuario->fecha_inicio_suscripcion : $ahora,
                'fecha_fin_suscripcion' => $hasta,
            ])->save();

            $this->auditar($admin, self::ACCION_REGISTRAR_PAGO, $usuario, $datos['notas'] ?? null, [
                'pago_id' => $pago->id,
                'plan' => $plan->nombre,
                'monto' => (string) $pago->monto,
                'metodo' => $pago->metodo,
                'numero_operacion' => $numero,
                'antes' => $antes,
                'despues' => $this->estadoPlan($usuario),
            ]);

            return $pago;
        });
    }

    /**
     * Anula un pago (error de registro, reembolso…) y descuenta su periodo de la suscripción.
     * Si con eso la suscripción queda vencida, el cliente pasa a gratuito.
     */
    public function anularPago(?User $admin, Pago $pago, string $motivo): void
    {
        if ($pago->estaAnulado()) {
            throw ValidationException::withMessages(['pago' => 'Este pago ya estaba anulado.']);
        }

        DB::transaction(function () use ($admin, $pago, $motivo) {
            $usuario = $pago->user()->lockForUpdate()->firstOrFail();
            $antes = $this->estadoPlan($usuario);

            $pago->forceFill([
                'estado' => Pago::ANULADO,
                'anulado_en' => now(),
                'anulado_por' => $admin?->id,
                'motivo_anulacion' => $motivo,
            ])->save();

            if ($usuario->fecha_fin_suscripcion !== null) {
                $segundos = $pago->periodo_desde->diffInSeconds($pago->periodo_hasta, true);
                $nuevoFin = $usuario->fecha_fin_suscripcion->copy()->subSeconds((int) $segundos);

                $usuario->forceFill($nuevoFin->isFuture()
                    ? ['fecha_fin_suscripcion' => $nuevoFin]
                    : ['plan_suscripcion' => 'gratuito', 'fecha_fin_suscripcion' => null])->save();
            }

            $this->auditar($admin, self::ACCION_ANULAR_PAGO, $usuario, $motivo, [
                'pago_id' => $pago->id,
                'monto' => (string) $pago->monto,
                'antes' => $antes,
                'despues' => $this->estadoPlan($usuario),
            ]);
        });
    }

    /**
     * Pasa a gratuito a quienes se les venció el premium. Lo corre el programador de tareas
     * cada día; también se puede lanzar a mano con "php artisan suscripciones:vencer".
     */
    public function vencerSuscripciones(?Carbon $ahora = null): int
    {
        $ahora ??= now();
        $vencidos = 0;

        User::query()
            ->where('plan_suscripcion', 'premium')
            ->whereNotNull('fecha_fin_suscripcion')
            ->where('fecha_fin_suscripcion', '<', $ahora)
            ->where('es_superadmin', false)
            ->orderBy('id')
            ->each(function (User $usuario) use (&$vencidos) {
                DB::transaction(function () use ($usuario) {
                    $antes = $this->estadoPlan($usuario);
                    $usuario->forceFill(['plan_suscripcion' => 'gratuito'])->save();

                    $this->auditar(null, self::ACCION_VENCIMIENTO, $usuario, 'Venció la suscripción premium.', [
                        'antes' => $antes,
                        'despues' => $this->estadoPlan($usuario),
                    ]);
                });
                $vencidos++;
            });

        return $vencidos;
    }

    private function estadoPlan(User $usuario): array
    {
        return [
            'plan' => $usuario->plan_suscripcion,
            'fecha_fin' => $usuario->fecha_fin_suscripcion?->toDateString(),
        ];
    }

    private function auditar(?User $admin, string $accion, User $usuario, ?string $motivo, array $detalle): void
    {
        AdminAuditoria::create([
            'admin_id' => $admin?->id,
            'accion' => $accion,
            'usuario_afectado_id' => $usuario->id,
            'motivo' => $motivo,
            'detalle' => $detalle,
            'fecha' => now(),
        ]);
    }
}
