<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditoriaFichaje;
use App\Models\User;
use Illuminate\Http\Request;

class AuditoriaFichajeController extends Controller
{
    public function index(Request $request)
    {
        $query = AuditoriaFichaje::with([
            'user',
            'fichaje',
            'fichaje.user',
            'fichaje.user.sede',
            'fichaje.user.departamento',
        ])
            ->orderByDesc('created_at');

        if ($request->filled('buscar')) {
            $buscar = $request->buscar;

            $query->where(function ($q) use ($buscar) {
                $q->whereHas('user', function ($sub) use ($buscar) {
                    $sub->where('name', 'like', "%{$buscar}%")
                        ->orWhere('apellidos', 'like', "%{$buscar}%")
                        ->orWhere('email', 'like', "%{$buscar}%");
                });

                $q->orWhereHas('fichaje.user', function ($sub) use ($buscar) {
                    $sub->where('name', 'like', "%{$buscar}%")
                        ->orWhere('apellidos', 'like', "%{$buscar}%")
                        ->orWhere('email', 'like', "%{$buscar}%")
                        ->orWhere('dni', 'like', "%{$buscar}%");
                });
            });
        }

        if ($request->filled('accion')) {
            $query->where('accion', $request->accion);
        }

        if ($request->filled('fecha_desde')) {
            $query->whereDate('created_at', '>=', $request->fecha_desde);
        }

        if ($request->filled('fecha_hasta')) {
            $query->whereDate('created_at', '<=', $request->fecha_hasta);
        }

        $auditorias = $query->paginate(20)->withQueryString();

        $acciones = AuditoriaFichaje::select('accion')
            ->distinct()
            ->orderBy('accion')
            ->pluck('accion');

        return view('admin.auditoria.index', compact(
            'auditorias',
            'acciones'
        ));
    }
}