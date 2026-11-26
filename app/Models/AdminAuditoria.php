<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdminAuditoria extends Model
{
    protected $table = 'admin_auditoria';

    public $timestamps = false;

    protected $fillable = ['admin_id', 'accion', 'usuario_afectado_id', 'motivo', 'detalle', 'fecha'];

    protected $casts = [
        'detalle' => 'array',
        'fecha' => 'datetime',
    ];

    public function admin()
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function usuarioAfectado()
    {
        return $this->belongsTo(User::class, 'usuario_afectado_id');
    }
}
