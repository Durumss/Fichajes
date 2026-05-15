<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class AuditoriaFichaje extends Model
{
    use HasFactory;

    protected $table = 'auditoria_fichajes';

    protected $fillable = [
        'fichaje_id',
        'user_id',
        'accion',
        'valor_anterior',
        'valor_nuevo',
        'ip',
        'dispositivo',
    ];

    protected $casts = [
        'valor_anterior' => 'array',
        'valor_nuevo' => 'array',
    ];

    public function fichaje()
    {
        return $this->belongsTo(Fichaje::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}