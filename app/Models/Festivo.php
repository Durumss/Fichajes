<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Festivo extends Model
{
    use HasFactory;

    protected $fillable = [
        'nombre',
        'fecha',
        'tipo',
        'sede_id',
        'activo',
    ];

    protected $casts = [
        'fecha' => 'date',
        'activo' => 'boolean',
    ];

    public function sede()
    {
        return $this->belongsTo(Sede::class);
    }
}