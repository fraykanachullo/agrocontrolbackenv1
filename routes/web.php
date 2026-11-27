<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Comprobantes de pago: archivos privados, solo para superadmins del panel.
Route::get('/admin/comprobantes/{pago}', function (\App\Models\Pago $pago) {
    $user = auth()->user();
    abort_unless($user && $user->es_superadmin && ! $user->estaSuspendido(), 403);
    abort_unless($pago->comprobante_path && \Illuminate\Support\Facades\Storage::disk('local')->exists($pago->comprobante_path), 404);

    return \Illuminate\Support\Facades\Storage::disk('local')->response($pago->comprobante_path);
})->middleware(['web', 'auth'])->name('admin.comprobante');

Route::get('/reset-password/{token}', function (string $token) {
    return view('auth.reset-password', [
        'token' => $token,
        'email' => request('email'),
    ]);
})->name('password.reset');
