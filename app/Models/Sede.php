<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Sede extends Model
{
    use HasFactory;

    protected $fillable = [
        'nombre',
        'provincia',
        'direccion',
        'activa',
    ];

    public function users()
    {
        return $this->hasMany(User::class);
    }
}

