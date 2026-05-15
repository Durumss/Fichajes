<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Fichaje extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'tipo',
        'fecha',
        'hora',
        'ip',
        'dispositivo',
        'latitud',
        'longitud',
        'observaciones',
        'estado',
    ];

    protected $casts = [
        'fecha' => 'date',
        'latitud' => 'decimal:7',
        'longitud' => 'decimal:7',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function solicitudesCorreccion()
    {
        return $this->hasMany(SolicitudCorreccionFichaje::class);
    }

    public function auditorias()
    {
        return $this->hasMany(AuditoriaFichaje::class);
    }
}