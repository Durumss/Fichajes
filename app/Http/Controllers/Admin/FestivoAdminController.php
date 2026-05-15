<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Festivo;
use App\Models\Sede;
use Illuminate\Http\Request;

class FestivoAdminController extends Controller
{
    public function index(Request $request)
    {
        $query = Festivo::with('sede')
            ->orderByDesc('fecha')
            ->orderBy('nombre');

        if ($request->filled('buscar')) {
            $buscar = $request->buscar;

            $query->where(function ($q) use ($buscar) {
                $q->where('nombre', 'like', "%{$buscar}%");
            });
        }

        if ($request->filled('tipo')) {
            $query->where('tipo', $request->tipo);
        }

        if ($request->filled('sede_id')) {
            $query->where('sede_id', $request->sede_id);
        }

        if ($request->filled('fecha_desde')) {
            $query->whereDate('fecha', '>=', $request->fecha_desde);
        }

        if ($request->filled('fecha_hasta')) {
            $query->whereDate('fecha', '<=', $request->fecha_hasta);
        }

        if ($request->filled('activo')) {
            $query->where('activo', $request->activo);
        }

        $festivos = $query->paginate(20)->withQueryString();

        $sedes = Sede::where('activa', true)
            ->orderBy('nombre')
            ->get();

        return view('admin.festivos.index', compact(
            'festivos',
            'sedes'
        ));
    }

    public function create()
    {
        $sedes = Sede::where('activa', true)
            ->orderBy('nombre')
            ->get();

        return view('admin.festivos.create', compact('sedes'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'fecha' => ['required', 'date'],
            'tipo' => ['required', 'in:nacional,autonomico,local,empresa'],
            'sede_id' => ['nullable', 'exists:sedes,id'],
            'activo' => ['required', 'boolean'],
        ]);

        Festivo::create($request->only([
            'nombre',
            'fecha',
            'tipo',
            'sede_id',
            'activo',
        ]));

        return redirect()
            ->route('admin.festivos.index')
            ->with('success', 'Festivo creado correctamente.');
    }

    public function edit(Festivo $festivo)
    {
        $sedes = Sede::where('activa', true)
            ->orderBy('nombre')
            ->get();

        return view('admin.festivos.edit', compact(
            'festivo',
            'sedes'
        ));
    }

    public function update(Request $request, Festivo $festivo)
    {
        $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'fecha' => ['required', 'date'],
            'tipo' => ['required', 'in:nacional,autonomico,local,empresa'],
            'sede_id' => ['nullable', 'exists:sedes,id'],
            'activo' => ['required', 'boolean'],
        ]);

        $festivo->update($request->only([
            'nombre',
            'fecha',
            'tipo',
            'sede_id',
            'activo',
        ]));

        return redirect($request->input('volver', route('admin.festivos.index')))
    ->with('success', 'Festivo actualizado correctamente.');
    }

    public function destroy(Festivo $festivo)
    {
        $festivo->delete();

        return redirect()
            ->route('admin.festivos.index')
            ->with('success', 'Festivo eliminado correctamente.');
    }
}
