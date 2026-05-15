<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SolicitudCorreccionFichaje;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Fichaje;
use App\Models\AuditoriaFichaje;
use Illuminate\Support\Facades\DB;


class SolicitudCorreccionAdminController extends Controller
{
    public function index(Request $request)
    {
        $query = SolicitudCorreccionFichaje::with([
            'user',
            'user.sede',
            'user.departamento',
            'fichaje',
            'revisor',
        ])
            ->orderByRaw("FIELD(estado, 'pendiente', 'aprobada', 'rechazada')")
            ->orderByDesc('created_at');

        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        if ($request->filled('buscar')) {
            $buscar = $request->buscar;

            $query->whereHas('user', function ($q) use ($buscar) {
                $q->where('name', 'like', "%{$buscar}%")
                    ->orWhere('apellidos', 'like', "%{$buscar}%")
                    ->orWhere('email', 'like', "%{$buscar}%")
                    ->orWhere('dni', 'like', "%{$buscar}%");
            });
        }

        $solicitudes = $query->paginate(20)->withQueryString();

        return view('admin.solicitudes.index', compact('solicitudes'));
    }

    public function rechazar(Request $request, SolicitudCorreccionFichaje $solicitud)
    {
        $request->validate([
            'respuesta_admin' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($solicitud->estado !== 'pendiente') {
            return back()->with('error', 'Esta solicitud ya ha sido revisada.');
        }

        $solicitud->update([
            'estado' => 'rechazada',
            'revisado_por' => Auth::id(),
            'revisado_en' => now(),
            'respuesta_admin' => $request->respuesta_admin ?: 'Solicitud rechazada por administración.',
        ]);

        return back()->with('success', 'Solicitud rechazada correctamente.');
    }

    public function aprobar(Request $request, SolicitudCorreccionFichaje $solicitud)
    {
        $request->validate([
            'respuesta_admin' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($solicitud->estado !== 'pendiente') {
            return back()->with('error', 'Esta solicitud ya ha sido revisada.');
        }

        DB::transaction(function () use ($request, $solicitud) {
            $adminId = Auth::id();

            if ($solicitud->tipo_solicitud === 'crear') {
                $fichaje = Fichaje::create([
                    'user_id' => $solicitud->user_id,
                    'tipo' => $solicitud->tipo_fichaje,
                    'fecha' => $solicitud->fecha_propuesta,
                    'hora' => $solicitud->hora_propuesta,
                    'ip' => $request->ip(),
                    'dispositivo' => 'Creado por aprobación administrativa',
                    'observaciones' => 'Creado desde solicitud de corrección #' . $solicitud->id,
                    'estado' => 'modificado',
                ]);

                AuditoriaFichaje::create([
                    'fichaje_id' => $fichaje->id,
                    'user_id' => $adminId,
                    'accion' => 'aprobada_correccion',
                    'valor_anterior' => null,
                    'valor_nuevo' => $fichaje->toArray(),
                    'ip' => $request->ip(),
                    'dispositivo' => $request->userAgent(),
                ]);
            }

            if ($solicitud->tipo_solicitud === 'modificar') {
                $fichaje = Fichaje::where('id', $solicitud->fichaje_id)
                    ->where('user_id', $solicitud->user_id)
                    ->firstOrFail();

                $valorAnterior = $fichaje->toArray();

                $fichaje->update([
                    'tipo' => $solicitud->tipo_fichaje,
                    'fecha' => $solicitud->fecha_propuesta,
                    'hora' => $solicitud->hora_propuesta,
                    'estado' => 'modificado',
                    'observaciones' => trim(($fichaje->observaciones ?? '') . "\nModificado desde solicitud de corrección #" . $solicitud->id),
                ]);

                AuditoriaFichaje::create([
                    'fichaje_id' => $fichaje->id,
                    'user_id' => $adminId,
                    'accion' => 'modificado',
                    'valor_anterior' => $valorAnterior,
                    'valor_nuevo' => $fichaje->fresh()->toArray(),
                    'ip' => $request->ip(),
                    'dispositivo' => $request->userAgent(),
                ]);
            }

            if ($solicitud->tipo_solicitud === 'anular') {
                $fichaje = Fichaje::where('id', $solicitud->fichaje_id)
                    ->where('user_id', $solicitud->user_id)
                    ->firstOrFail();

                $valorAnterior = $fichaje->toArray();

                $fichaje->update([
                    'estado' => 'anulado',
                    'observaciones' => trim(($fichaje->observaciones ?? '') . "\nAnulado desde solicitud de corrección #" . $solicitud->id),
                ]);

                AuditoriaFichaje::create([
                    'fichaje_id' => $fichaje->id,
                    'user_id' => $adminId,
                    'accion' => 'anulado',
                    'valor_anterior' => $valorAnterior,
                    'valor_nuevo' => $fichaje->fresh()->toArray(),
                    'ip' => $request->ip(),
                    'dispositivo' => $request->userAgent(),
                ]);
            }

            $solicitud->update([
                'estado' => 'aprobada',
                'revisado_por' => $adminId,
                'revisado_en' => now(),
                'respuesta_admin' => $request->respuesta_admin ?: 'Solicitud aprobada por administración.',
            ]);
        });

        return back()->with('success', 'Solicitud aprobada correctamente.');
    }
}
