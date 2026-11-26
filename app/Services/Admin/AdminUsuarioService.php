<?php

namespace App\Services\Admin;

use App\Models\AdminAuditoria;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Acciones del panel de superadministrador sobre las cuentas de los agricultores.
 * Cada acción deja su registro en admin_auditoria dentro de la misma transacción.
 */
class AdminUsuarioService
{
    public const ACCION_SUSPENDER = 'suspender';
    public const ACCION_REACTIVAR = 'reactivar';
    public const ACCION_CAMBIAR_PLAN = 'cambiar_plan';

    public const PLANES = ['gratuito', 'premium'];

    public function suspender(User $admin, User $usuario, string $motivo): void
    {
        if ($admin->is($usuario)) {
            throw new InvalidArgumentException('No puedes suspender tu propia cuenta.');
        }

        DB::transaction(function () use ($admin, $usuario, $motivo) {
            $usuario->forceFill([
                'suspendido_en' => now(),
                'motivo_suspension' => $motivo,
            ])->save();

            $this->auditar($admin, self::ACCION_SUSPENDER, $usuario, $motivo);
        });
    }

    public function reactivar(User $admin, User $usuario, ?string $motivo = null): void
    {
        DB::transaction(function () use ($admin, $usuario, $motivo) {
            $suspendidoEn = $usuario->suspendido_en;

            $usuario->forceFill([
                'suspendido_en' => null,
                'motivo_suspension' => null,
            ])->save();

            $this->auditar($admin, self::ACCION_REACTIVAR, $usuario, $motivo, [
                'suspendido_desde' => $suspendidoEn?->toIso8601String(),
            ]);
        });
    }

    public function cambiarPlan(User $admin, User $usuario, string $plan, ?string $fechaFin, ?string $motivo = null): void
    {
        if (! in_array($plan, self::PLANES, true)) {
            throw new InvalidArgumentException("Plan no válido: {$plan}");
        }

        DB::transaction(function () use ($admin, $usuario, $plan, $fechaFin, $motivo) {
            $antes = [
                'plan' => $usuario->plan_suscripcion,
                'fecha_fin' => $usuario->fecha_fin_suscripcion?->toDateString(),
            ];

            $fin = $plan === 'premium' && $fechaFin ? Carbon::parse($fechaFin)->endOfDay() : null;

            $usuario->forceFill([
                'plan_suscripcion' => $plan,
                'fecha_inicio_suscripcion' => $plan === 'premium' && $usuario->plan_suscripcion !== 'premium'
                    ? now()
                    : $usuario->fecha_inicio_suscripcion,
                'fecha_fin_suscripcion' => $fin,
            ])->save();

            $this->auditar($admin, self::ACCION_CAMBIAR_PLAN, $usuario, $motivo, [
                'antes' => $antes,
                'despues' => ['plan' => $plan, 'fecha_fin' => $fin?->toDateString()],
            ]);
        });
    }

    private function auditar(User $admin, string $accion, User $usuario, ?string $motivo, array $detalle = []): void
    {
        AdminAuditoria::create([
            'admin_id' => $admin->id,
            'accion' => $accion,
            'usuario_afectado_id' => $usuario->id,
            'motivo' => $motivo,
            'detalle' => $detalle ?: null,
            'fecha' => now(),
        ]);
    }
}
