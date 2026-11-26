<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Dispositivo extends Model
{
    protected $table = 'dispositivos';

    protected $fillable = ['user_id', 'version_app', 'ultima_ruta', 'ultimo_contacto'];

    protected $casts = ['ultimo_contacto' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
