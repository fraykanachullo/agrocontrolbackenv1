<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

/** Planes de ejemplo: los precios se cambian desde el panel (Negocio → Planes). */
class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $planes = [
            ['nombre' => 'Premium mensual', 'precio' => 29.90, 'duracion_dias' => 30, 'orden' => 1,
                'descripcion' => 'Reportes PDF/Excel y todas las funciones premium por un mes.'],
            ['nombre' => 'Premium por campaña', 'precio' => 79.90, 'duracion_dias' => 120, 'orden' => 2,
                'descripcion' => 'Cubre una campaña completa (unos 4 meses).'],
            ['nombre' => 'Premium anual', 'precio' => 249.00, 'duracion_dias' => 365, 'orden' => 3,
                'descripcion' => 'Un año completo con descuento.'],
        ];

        foreach ($planes as $plan) {
            Plan::firstOrCreate(['nombre' => $plan['nombre']], $plan + ['nivel' => 'premium', 'activo' => true]);
        }
    }
}
