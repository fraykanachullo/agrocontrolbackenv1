<?php

return [
    // Con menos espacio libre que esto no se aceptan más archivos: si el disco
    // se llena, la base de datos deja de funcionar para todos.
    'disco_minimo_mb' => (int) env('DISCO_MINIMO_MB', 2048),
];
