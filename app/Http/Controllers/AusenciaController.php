<?php

namespace App\Http\Controllers;

use App\Models\Ausencia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AusenciaController extends Controller
{
    public function index()
    {
        $ausencias = Ausencia::where('user_id', Auth::id())
            ->orderByDesc('fecha_inicio')
            ->paginate(15);

        return view('ausencias.index', compact('ausencias'));
    }

    public function create()
    {
        return view('ausencias.create');
    }

    public function store(Request $request)
    {
        $request->validate([
            'tipo' => ['required', 'in:vacaciones,baja_medica,permiso_retribuido,asunto_propio,ausencia_justificada,teletrabajo'],
            'fecha_inicio' => ['required', 'date'],
            'fecha_fin' => ['required', 'date', 'after_or_equal:fecha_inicio'],
            'motivo' => ['nullable', 'string', 'max:2000'],
        ]);

        Ausencia::create([
            'user_id' => Auth::id(),
            'tipo' => $request->tipo,
            'fecha_inicio' => $request->fecha_inicio,
            'fecha_fin' => $request->fecha_fin,
            'motivo' => $request->motivo,
            'estado' => 'pendiente',
        ]);

        return redirect()
            ->route('ausencias.index')
            ->with('success', 'Solicitud de ausencia enviada correctamente.');
    }
}