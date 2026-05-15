<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasFactory, Notifiable, HasRoles;

    protected $fillable = [
        'name',
        'apellidos',
        'email',
        'password',
        'dni',
        'telefono',
        'sede_id',
        'departamento_id',
        'activo',
        'responsable_id',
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
            'activo' => 'boolean',
        ];
    }

    public function sede()
    {
        return $this->belongsTo(Sede::class);
    }

    public function departamento()
    {
        return $this->belongsTo(Departamento::class);
    }

    public function fichajes()
    {
        return $this->hasMany(Fichaje::class);
    }

    public function horarios()
    {
        return $this->hasMany(Horario::class);
    }

    public function solicitudesCorreccionFichajes()
    {
        return $this->hasMany(SolicitudCorreccionFichaje::class);
    }

    public function auditoriasFichajes()
    {
        return $this->hasMany(AuditoriaFichaje::class);
    }

    public function responsable()
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }

    public function trabajadoresAsignados()
    {
        return $this->hasMany(User::class, 'responsable_id');
    }

    public function scopeVisiblesPara($query, User $visor)
    {
        if ($visor->hasRole('administrador')) {
            return $query;
        }

        if ($visor->hasRole('responsable')) {
            return $query->where('responsable_id', $visor->id);
        }

        return $query->where('id', $visor->id);
    }

    public function esResponsableDe(User $usuario): bool
    {
        if ($this->hasRole('administrador')) {
            return true;
        }

        if ($this->hasRole('responsable')) {
            return (int) $usuario->responsable_id === (int) $this->id;
        }

        return (int) $usuario->id === (int) $this->id;
    }
}
