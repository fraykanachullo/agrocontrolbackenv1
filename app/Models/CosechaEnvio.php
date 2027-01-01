<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CosechaEnvio extends Model
{
    use HasFactory;

    protected $table = 'cosechas_envios';

    protected $fillable = [
        'campana_id',
        'tipo_venta',
        'modo_cosecha',
        'tipo_calculo_venta',
        'unidad_empaque',
        'total_bultos',
        'peso_total_kg',
        'cantidad_unidades',
        'conductor',
        'mercado_destino',
        'estado',
        'precio_unitario',
        'descuentos_logistica',
        'monto_neto_final',
        'fecha_envio',
        'fecha_liquidacion',
        'fecha_salida',
        'fecha_recepcion',
        'fecha_cobro',
        'cobrado',
        'uuid_local',
        'is_synced'
    ];

    protected $casts = [
        'total_bultos' => 'integer',
        'peso_total_kg' => 'decimal:2',
        'cantidad_unidades' => 'decimal:2',
        'precio_unitario' => 'decimal:2',
        'descuentos_logistica' => 'decimal:2',
        'monto_neto_final' => 'decimal:2',
        'fecha_envio' => 'date',
        'fecha_liquidacion' => 'date',
        'fecha_salida' => 'date',
        'fecha_recepcion' => 'date',
        'fecha_cobro' => 'date',
        'cobrado' => 'boolean',
        'is_synced' => 'boolean'
    ];

    public function campana()
    {
        return $this->belongsTo(Campana::class);
    }

    public function detalles()
    {
        return $this->hasMany(CosechaEnvioDetalle::class, 'cosecha_envio_id');
    }
}