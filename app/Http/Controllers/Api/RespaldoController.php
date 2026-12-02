<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Respaldo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Respaldo en la nube: la app sube el mismo .zip que se comparte a mano, con
 * todo lo del teléfono (también lo que aún no se sincroniza: hojas, fotos…).
 */
class RespaldoController extends Controller
{
    private const DISCO = 'local';

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => Respaldo::where('user_id', $request->user()->id)
                ->latest('id')
                ->get()
                ->map(fn (Respaldo $r) => $this->datos($r)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'archivo' => 'required|file|max:51200',
            'sha256' => ['required', 'regex:/^[0-9a-f]{64}$/'],
        ]);

        $archivo = $request->file('archivo');
        $huella = hash_file('sha256', $archivo->getRealPath());

        // Un .zip empieza con "PK"; la huella descarta subidas cortadas.
        if (file_get_contents($archivo->getRealPath(), false, null, 0, 2) !== 'PK') {
            throw ValidationException::withMessages(['archivo' => 'El archivo no es un respaldo de AgroControl.']);
        }
        if (! hash_equals($huella, $request->input('sha256'))) {
            throw ValidationException::withMessages(['archivo' => 'El respaldo llegó incompleto. Vuelve a intentarlo.']);
        }

        $usuario = $request->user();
        $ruta = $archivo->storeAs("respaldos/{$usuario->id}", now()->format('Ymd_His') . '_' . Str::random(8) . '.zip', self::DISCO);
        abort_if($ruta === false, 500, 'No se pudo guardar el respaldo.');

        $respaldo = Respaldo::create([
            'user_id' => $usuario->id,
            'ruta' => $ruta,
            'bytes' => $archivo->getSize(),
            'sha256' => $huella,
            'version_app' => mb_substr((string) $request->header('X-App-Version'), 0, 50) ?: null,
        ]);

        // Recién con la copia nueva guardada se borran las más viejas.
        Respaldo::where('user_id', $usuario->id)->latest('id')->get()
            ->slice(Respaldo::CONSERVAR)
            ->each(function (Respaldo $viejo) {
                Storage::disk(self::DISCO)->delete($viejo->ruta);
                $viejo->delete();
            });

        return response()->json(['success' => true, 'data' => $this->datos($respaldo), 'message' => 'Respaldo guardado.'], 201);
    }

    public function descargar(Request $request, int $id): StreamedResponse
    {
        $respaldo = Respaldo::where('user_id', $request->user()->id)->findOrFail($id);
        abort_unless(Storage::disk(self::DISCO)->exists($respaldo->ruta), 404, 'El archivo del respaldo no está disponible.');

        return Storage::disk(self::DISCO)->download($respaldo->ruta, 'agrocontrol_respaldo.zip', ['Content-Type' => 'application/zip']);
    }

    private function datos(Respaldo $r): array
    {
        return [
            'id' => $r->id,
            'fecha' => $r->created_at,
            'bytes' => $r->bytes,
            'sha256' => $r->sha256,
            'version_app' => $r->version_app,
        ];
    }
}
