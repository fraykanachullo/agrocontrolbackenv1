<?php

namespace App\Console\Commands;

use App\Services\Admin\SuscripcionService;
use Illuminate\Console\Command;

class VencerSuscripciones extends Command
{
    protected $signature = 'suscripciones:vencer';

    protected $description = 'Pasa a gratuito a los clientes cuyo premium ya venció (queda en la auditoría).';

    public function handle(SuscripcionService $servicio): int
    {
        $total = $servicio->vencerSuscripciones();

        $this->info($total === 1 ? '1 suscripción vencida.' : "{$total} suscripciones vencidas.");

        return self::SUCCESS;
    }
}
