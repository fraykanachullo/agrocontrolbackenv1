<?php

namespace App\Http\Controllers;

abstract class Controller
{
    /** Filas por página: lo que pida la app, hasta 100. */
    protected function porPagina(\Illuminate\Http\Request $request): int
    {
        return min(max($request->integer('per_page', 20), 1), 100);
    }

    protected function paginated(string $resourceClass, $paginator): array
    {
        return [
            'success' => true,
            'data' => $resourceClass::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }
}
