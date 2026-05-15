<?php

namespace App\Http\Controllers;

use App\Models\Fichaje;
use App\Models\SolicitudCorreccionFichaje;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SolicitudCorreccionFichajeController extends Controller
{
    public function index()
    {
        $solicitudes = SolicitudCorreccionFichaje::with('fichaje')
            ->where('user_id', Auth::id())
            ->orderByDesc('created_at')
            ->paginate(15);

        return view('solicitudes.index', compact('solicitudes'));
    }

    public function create(Request $request)
    {
        $user = Auth::user();

        $fichajes = Fichaje::where('user_id', $user->id)
            ->where('estado', '!=', 'anulado')
            ->orderByDesc('fecha')
            ->orderByDesc('hora')
            ->limit(50)
            ->get();

        return view('solicitudes.create', compact('fichajes'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'tipo_solicitud' => ['required', 'in:crear,modificar,anular'],
            'fichaje_id' => ['nullable', 'exists:fichajes,id'],
            'tipo_fichaje' => ['nullable', 'in:entrada,salida,pausa_inicio,pausa_fin'],
            'fecha_propuesta' => ['nullable', 'date'],
            'hora_propuesta' => ['nullable', 'date_format:H:i'],
            'motivo' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        if (in_array($request->tipo_solicitud, ['modificar', 'anular']) && !$request->fichaje_id) {
            return back()
                ->withInput()
                ->withErrors([
                    'fichaje_id' => 'Debes seleccionar el fichaje que quieres modificar o anular.',
                ]);
        }

        if (in_array($request->tipo_solicitud, ['crear', 'modificar'])) {
            if (!$request->tipo_fichaje || !$request->fecha_propuesta || !$request->hora_propuesta) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'fecha_propuesta' => 'Para crear o modificar un fichaje debes indicar tipo, fecha y hora propuesta.',
                    ]);
            }
        }

        if ($request->fichaje_id) {
            $fichaje = Fichaje::where('id', $request->fichaje_id)
                ->where('user_id', Auth::id())
                ->first();

            if (!$fichaje) {
                abort(403, 'No puedes solicitar correcciones sobre fichajes de otro usuario.');
            }
        }

        SolicitudCorreccionFichaje::create([
            'user_id' => Auth::id(),
            'fichaje_id' => $request->fichaje_id,
            'tipo_solicitud' => $request->tipo_solicitud,
            'tipo_fichaje' => $request->tipo_fichaje,
            'fecha_propuesta' => $request->fecha_propuesta,
            'hora_propuesta' => $request->hora_propuesta,
            'motivo' => $request->motivo,
            'estado' => 'pendiente',
        ]);

        return redirect()
            ->route('solicitudes.index')
            ->with('success', 'Solicitud enviada correctamente. Queda pendiente de revisión.');
    }
}