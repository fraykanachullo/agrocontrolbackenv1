<x-filament-widgets::widget>
    <div class="ac-saludo">
        <div>
            <p class="ac-saludo__fecha">{{ $fecha }}</p>
            <h1 class="ac-saludo__titulo">{{ $saludo }}</h1>
            <p class="ac-saludo__texto">
                {{ number_format($clientes) }} {{ $clientes === 1 ? 'cliente' : 'clientes' }}
                · {{ number_format($hectareas, 1) }} ha gestionadas
                · {{ number_format($campanasActivas) }} {{ $campanasActivas === 1 ? 'campaña activa' : 'campañas activas' }}
            </p>
        </div>

        @if ($rechazos24h > 0)
            <a href="{{ \App\Filament\Resources\SyncRechazoResource::getUrl() }}" class="ac-saludo__estado ac-saludo__estado--alerta">
                <span class="ac-punto"></span>
                {{ $rechazos24h }} {{ $rechazos24h === 1 ? 'rechazo' : 'rechazos' }} de sincronización en 24 h
            </a>
        @else
            <span class="ac-saludo__estado">
                <span class="ac-punto"></span>
                Sincronización sin incidencias
            </span>
        @endif
    </div>
</x-filament-widgets::widget>
