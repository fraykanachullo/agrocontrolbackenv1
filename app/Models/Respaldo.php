<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Copia completa de un teléfono. El panel de administración nunca la abre. */
class Respaldo extends Model
{
    protected $table = 'respaldos';

    public const UPDATED_AT = null;

    /** Copias que se conservan por usuario. */
    public const CONSERVAR = 5;

    protected $fillable = ['user_id', 'ruta', 'bytes', 'sha256', 'version_app'];

    protected $casts = ['bytes' => 'integer'];
}
