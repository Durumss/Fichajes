<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ausencia;
use App\Models\Sede;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AusenciaAdminController extends Controller
{
    public function index(Request $request)
    {
        $query = Ausencia::with([
            'user',
            'user.sede',
            'user.departamento',
            'revisor',
        ])
            ->orderByRaw("FIELD(estado, 'pendiente', 'aprobada', 'rechazada')")
            ->orderByDesc('fecha_inicio');

        if ($request->filled('buscar')) {
            $buscar = $request->buscar;

            $query->whereHas('user', function ($q) use ($buscar) {
                $q->where('name', 'like', "%{$buscar}%")
                    ->orWhere('apellidos', 'like', "%{$buscar}%")
                    ->orWhere('email', 'like', "%{$buscar}%")
                    ->orWhere('dni', 'like', "%{$buscar}%");
            });
        }

        if ($request->filled('tipo')) {
            $query->where('tipo', $request->tipo);
        }

        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        if ($request->filled('sede_id')) {
            $query->whereHas('user', function ($q) use ($request) {
                $q->where('sede_id', $request->sede_id);
            });
        }

        if ($request->filled('fecha_desde')) {
            $query->whereDate('fecha_fin', '>=', $request->fecha_desde);
        }

        if ($request->filled('fecha_hasta')) {
            $query->whereDate('fecha_inicio', '<=', $request->fecha_hasta);
        }

        $ausencias = $query->paginate(20)->withQueryString();

        $sedes = Sede::where('activa', true)
            ->orderBy('nombre')
            ->get();

        return view('admin.ausencias.index', compact(
            'ausencias',
            'sedes'
        ));
    }

    public function aprobar(Request $request, Ausencia $ausencia)
    {
        $request->validate([
            'respuesta_admin' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($ausencia->estado !== 'pendiente') {
            return back()->with('error', 'Esta ausencia ya ha sido revisada.');
        }

        $ausencia->update([
            'estado' => 'aprobada',
            'revisado_por' => Auth::id(),
            'revisado_en' => now(),
            'respuesta_admin' => $request->respuesta_admin ?: 'Ausencia aprobada por administración.',
        ]);

        return back()->with('success', 'Ausencia aprobada correctamente.');
    }

    public function rechazar(Request $request, Ausencia $ausencia)
    {
        $request->validate([
            'respuesta_admin' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($ausencia->estado !== 'pendiente') {
            return back()->with('error', 'Esta ausencia ya ha sido revisada.');
        }

        $ausencia->update([
            'estado' => 'rechazada',
            'revisado_por' => Auth::id(),
            'revisado_en' => now(),
            'respuesta_admin' => $request->respuesta_admin ?: 'Ausencia rechazada por administración.',
        ]);

        return back()->with('success', 'Ausencia rechazada correctamente.');
    }
}