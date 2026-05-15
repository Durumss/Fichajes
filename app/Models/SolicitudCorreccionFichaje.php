<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class SolicitudCorreccionFichaje extends Model
{
    use HasFactory;

    protected $table = 'solicitudes_correccion_fichajes';

    protected $fillable = [
        'user_id',
        'fichaje_id',
        'tipo_solicitud',
        'tipo_fichaje',
        'fecha_propuesta',
        'hora_propuesta',
        'motivo',
        'estado',
        'revisado_por',
        'revisado_en',
        'respuesta_admin',
    ];

    protected $casts = [
        'fecha_propuesta' => 'date',
        'revisado_en' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function fichaje()
    {
        return $this->belongsTo(Fichaje::class);
    }

    public function revisor()
    {
        return $this->belongsTo(User::class, 'revisado_por');
    }
}