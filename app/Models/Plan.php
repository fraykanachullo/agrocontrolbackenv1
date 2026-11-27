<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $table = 'planes';

    public const NIVELES = ['premium' => 'Premium', 'gratuito' => 'Gratuito'];

    protected $fillable = ['nombre', 'nivel', 'precio', 'duracion_dias', 'descripcion', 'activo', 'orden'];

    protected $casts = [
        'precio' => 'decimal:2',
        'duracion_dias' => 'integer',
        'activo' => 'boolean',
        'orden' => 'integer',
    ];

    public function pagos()
    {
        return $this->hasMany(Pago::class);
    }

    public function scopeActivos(Builder $query): Builder
    {
        return $query->where('activo', true)->orderBy('orden')->orderBy('precio');
    }

    /** "Premium anual · S/ 299.00 · 365 días" */
    public function etiqueta(): string
    {
        return $this->nombre . ' · S/ ' . number_format((float) $this->precio, 2) . ' · ' . $this->duracion_dias . ' días';
    }
}
