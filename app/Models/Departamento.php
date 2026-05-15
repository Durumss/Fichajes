<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Departamento extends Model
{
    use HasFactory;

    protected $fillable = [
        'nombre',
        'activo',
    ];

    public function users()
    {
        return $this->hasMany(User::class);
    }
}