<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Pago de un cliente a AgroControl por un plan. */
class Pago extends Model
{
    protected $table = 'pagos';

    public const CONFIRMADO = 'confirmado';
    public const ANULADO = 'anulado';

    public const METODOS = [
        'yape' => 'Yape',
        'plin' => 'Plin',
        'transferencia' => 'Transferencia',
        'deposito' => 'Depósito',
        'efectivo' => 'Efectivo',
        'otro' => 'Otro',
    ];

    protected $fillable = [
        'user_id', 'plan_id', 'monto', 'moneda', 'metodo', 'numero_operacion', 'fecha_pago',
        'periodo_desde', 'periodo_hasta', 'comprobante_path', 'notas', 'estado', 'registrado_por',
    ];

    protected $casts = [
        'monto' => 'decimal:2',
        'fecha_pago' => 'date',
        'periodo_desde' => 'datetime',
        'periodo_hasta' => 'datetime',
        'anulado_en' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }

    public function registradoPor()
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }

    public function anuladoPor()
    {
        return $this->belongsTo(User::class, 'anulado_por');
    }

    public function scopeConfirmados(Builder $query): Builder
    {
        return $query->where('estado', self::CONFIRMADO);
    }

    public function estaAnulado(): bool
    {
        return $this->estado === self::ANULADO;
    }
}
