<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasApiTokens;

    /**
     * es_superadmin, suspendido_en y motivo_suspension NO son asignables en masa:
     * solo el panel (con forceFill) o el seeder pueden cambiarlos.
     */
    protected $fillable = [
        'name',
        'nombre_completo',
        'email',
        'password',
        'tenant_id',
        'telefono',
        'plan_suscripcion',
        'fecha_inicio_suscripcion',
        'fecha_fin_suscripcion',
        'rol',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'fecha_inicio_suscripcion' => 'datetime',
            'fecha_fin_suscripcion' => 'datetime',
            'es_superadmin' => 'boolean',
            'suspendido_en' => 'datetime',
        ];
    }

    public function campanas()
    {
        return $this->hasMany(Campana::class);
    }

    public function dispositivos()
    {
        return $this->hasMany(Dispositivo::class);
    }

    public function syncRechazos()
    {
        return $this->hasMany(SyncRechazo::class);
    }

    public function pagos()
    {
        return $this->hasMany(Pago::class);
    }

    /** Acciones del panel que afectaron a esta cuenta. */
    public function auditoriasRecibidas()
    {
        return $this->hasMany(AdminAuditoria::class, 'usuario_afectado_id');
    }

    public function estaSuspendido(): bool
    {
        return $this->suspendido_en !== null;
    }

    /** Solo superadmins activos entran al panel /admin. */
    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin'
            && $this->es_superadmin
            && ! $this->estaSuspendido();
    }
}
