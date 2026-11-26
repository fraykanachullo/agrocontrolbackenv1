<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SyncRechazo extends Model
{
    protected $table = 'sync_rechazos';

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'tipo', 'uuid_local', 'error'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
