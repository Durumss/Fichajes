<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Fichaje;
use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Sede;
use App\Models\Departamento;
use App\Services\ResumenJornadaService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use App\Exports\JornadasExport;
use Maatwebsite\Excel\Facades\Excel;
use App\Services\ResumenMensualService;
use App\Exports\ResumenMensualExport;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Models\AuditoriaFichaje;
use Illuminate\Support\Facades\Auth;

class FichajeAdminController extends Controller
{
    public function index(Request $request)
    {
        $query = Fichaje::with(['user', 'user.sede', 'user.departamento'])
            ->whereHas('user', function ($q) {
                $q->visiblesPara(auth()->user());
            })
            ->orderByDesc('fecha')
            ->orderByDesc('hora');

        if ($request->filled('buscar')) {
            $buscar = $request->buscar;

            $query->whereHas('user', function ($q) use ($buscar) {
                $q->where('name', 'like', "%{$buscar}%")
                    ->orWhere('apellidos', 'like', "%{$buscar}%")
                    ->orWhere('email', 'like', "%{$buscar}%")
                    ->orWhere('dni', 'like', "%{$buscar}%");
            });
        }

        if ($request->filled('fecha_desde')) {
            $query->whereDate('fecha', '>=', $request->fecha_desde);
        }

        if ($request->filled('fecha_hasta')) {
            $query->whereDate('fecha', '<=', $request->fecha_hasta);
        }

        if ($request->filled('tipo')) {
            $query->where('tipo', $request->tipo);
        }

        $fichajes = $query->paginate(20)->withQueryString();

        return view('admin.fichajes.index', compact('fichajes'));
    }

    public function jornadas(Request $request, ResumenJornadaService $resumenJornadaService)
    {
        $fechaDesde = $request->filled('fecha_desde')
            ? Carbon::parse($request->fecha_desde)->toDateString()
            : now()->startOfMonth()->toDateString();

        $fechaHasta = $request->filled('fecha_hasta')
            ? Carbon::parse($request->fecha_hasta)->toDateString()
            : now()->toDateString();

        $usuariosQuery = User::with(['sede', 'departamento', 'responsable'])
            ->visiblesPara(auth()->user())
            ->where('activo', true)
            ->orderBy('name')
            ->orderBy('apellidos');

        if ($request->filled('buscar')) {
            $buscar = $request->buscar;

            $usuariosQuery->where(function ($q) use ($buscar) {
                $q->where('name', 'like', "%{$buscar}%")
                    ->orWhere('apellidos', 'like', "%{$buscar}%")
                    ->orWhere('email', 'like', "%{$buscar}%")
                    ->orWhere('dni', 'like', "%{$buscar}%");
            });
        }

        if ($request->filled('sede_id')) {
            $usuariosQuery->where('sede_id', $request->sede_id);
        }

        if ($request->filled('departamento_id')) {
            $usuariosQuery->where('departamento_id', $request->departamento_id);
        }

        $usuarios = $usuariosQuery->get();

        $periodo = CarbonPeriod::create($fechaDesde, $fechaHasta);

        $jornadas = collect();

        $filtroRevision = $request->input('revision');

        foreach ($usuarios as $usuario) {
            foreach ($periodo as $fecha) {
                $resumen = $resumenJornadaService->calcular($usuario, $fecha->toDateString());

                if ($resumen['estado'] === 'sin_fichajes') {
                    continue;
                }

                if ($filtroRevision === 'con_incidencias' && ! $resumen['tiene_incidencias']) {
                    continue;
                }

                if ($filtroRevision === 'sin_incidencias' && $resumen['tiene_incidencias']) {
                    continue;
                }

                if ($filtroRevision === 'incompletas' && $resumen['estado_horario'] !== 'incompleta') {
                    continue;
                }

                if ($filtroRevision === 'horas_extra' && $resumen['estado_horario'] !== 'horas_extra') {
                    continue;
                }

                if ($filtroRevision === 'completas' && $resumen['estado_horario'] !== 'completa') {
                    continue;
                }

                if ($filtroRevision === 'en_curso' && $resumen['estado_horario'] !== 'en_curso') {
                    continue;
                }

                if ($filtroRevision === 'sin_horario' && $resumen['estado_horario'] !== 'sin_horario') {
                    continue;
                }

                $jornadas->push([
                    'usuario' => $usuario,
                    'fecha' => $fecha->toDateString(),
                    'resumen' => $resumen,
                ]);
            }
        }

        $sedes = Sede::where('activa', true)->orderBy('nombre')->get();
        $departamentos = Departamento::where('activo', true)->orderBy('nombre')->get();

        // Paginación manual de la colección calculada
        $porPagina = (int) $request->input('por_pagina', 25);
        $porPagina = in_array($porPagina, [10, 25, 50, 100]) ? $porPagina : 25;

        $paginaActual = LengthAwarePaginator::resolveCurrentPage();

        $itemsPagina = $jornadas
            ->slice(($paginaActual - 1) * $porPagina, $porPagina)
            ->values();

        $jornadasPaginadas = new LengthAwarePaginator(
            $itemsPagina,
            $jornadas->count(),
            $porPagina,
            $paginaActual,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        return view('admin.jornadas.index', [
            'jornadas' => $jornadasPaginadas,
            'totalJornadas' => $jornadas->count(),
            'sedes' => $sedes,
            'departamentos' => $departamentos,
            'fechaDesde' => $fechaDesde,
            'fechaHasta' => $fechaHasta,
            'filtroRevision' => $filtroRevision,
            'porPagina' => $porPagina,
        ]);
    }

    public function exportarJornadas(Request $request)
    {
        $filtros = $request->only([
            'buscar',
            'fecha_desde',
            'fecha_hasta',
            'sede_id',
            'departamento_id',
            'revision',
        ]);

        $nombreArchivo = 'jornadas_' . now()->format('Y-m-d_H-i-s') . '.xlsx';

        return Excel::download(new JornadasExport($filtros), $nombreArchivo);
    }

    public function resumenMensual(Request $request, ResumenMensualService $resumenMensualService)
    {
        $mes = (int) $request->input('mes', now()->month);
        $anio = (int) $request->input('anio', now()->year);

        $usuariosQuery = User::with(['sede', 'departamento', 'responsable'])
            ->visiblesPara(auth()->user())
            ->where('activo', true)
            ->orderBy('name')
            ->orderBy('apellidos');

        if ($request->filled('buscar')) {
            $buscar = $request->buscar;

            $usuariosQuery->where(function ($q) use ($buscar) {
                $q->where('name', 'like', "%{$buscar}%")
                    ->orWhere('apellidos', 'like', "%{$buscar}%")
                    ->orWhere('email', 'like', "%{$buscar}%")
                    ->orWhere('dni', 'like', "%{$buscar}%");
            });
        }

        if ($request->filled('sede_id')) {
            $usuariosQuery->where('sede_id', $request->sede_id);
        }

        if ($request->filled('departamento_id')) {
            $usuariosQuery->where('departamento_id', $request->departamento_id);
        }

        $usuarios = $usuariosQuery->get();

        $resumenes = collect();

        foreach ($usuarios as $usuario) {
            $resumen = $resumenMensualService->calcular($usuario, $mes, $anio);

            // De momento mostramos solo usuarios con actividad en el mes
            if ($resumen['dias_trabajados'] === 0) {
                continue;
            }

            $resumenes->push($resumen);
        }

        $sedes = Sede::where('activa', true)->orderBy('nombre')->get();
        $departamentos = Departamento::where('activo', true)->orderBy('nombre')->get();

        $meses = [
            1 => 'Enero',
            2 => 'Febrero',
            3 => 'Marzo',
            4 => 'Abril',
            5 => 'Mayo',
            6 => 'Junio',
            7 => 'Julio',
            8 => 'Agosto',
            9 => 'Septiembre',
            10 => 'Octubre',
            11 => 'Noviembre',
            12 => 'Diciembre',
        ];

        $anios = range(now()->year - 2, now()->year + 1);

        // Paginación manual de la colección calculada
        $porPagina = (int) $request->input('por_pagina', 25);
        $porPagina = in_array($porPagina, [10, 25, 50, 100]) ? $porPagina : 25;

        $paginaActual = LengthAwarePaginator::resolveCurrentPage();

        $itemsPagina = $resumenes
            ->slice(($paginaActual - 1) * $porPagina, $porPagina)
            ->values();

        $resumenesPaginados = new LengthAwarePaginator(
            $itemsPagina,
            $resumenes->count(),
            $porPagina,
            $paginaActual,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        return view('admin.resumen-mensual.index', [
            'resumenes' => $resumenesPaginados,
            'totalResumenes' => $resumenes->count(),
            'sedes' => $sedes,
            'departamentos' => $departamentos,
            'meses' => $meses,
            'anios' => $anios,
            'mes' => $mes,
            'anio' => $anio,
            'porPagina' => $porPagina,
        ]);

        $anios = range(now()->year - 2, now()->year + 1);

        return view('admin.resumen-mensual.index', compact(
            'resumenes',
            'sedes',
            'departamentos',
            'meses',
            'anios',
            'mes',
            'anio'
        ));
    }

    public function exportarResumenMensual(Request $request)
    {
        $filtros = $request->only([
            'mes',
            'anio',
            'buscar',
            'sede_id',
            'departamento_id',
        ]);

        $mes = (int) ($filtros['mes'] ?? now()->month);
        $anio = (int) ($filtros['anio'] ?? now()->year);

        $nombreArchivo = 'resumen_mensual_' . $anio . '_' . str_pad($mes, 2, '0', STR_PAD_LEFT) . '.xlsx';

        return Excel::download(new ResumenMensualExport($filtros), $nombreArchivo);
    }

    public function detalleResumenMensual(
        Request $request,
        User $usuario,
        ResumenMensualService $resumenMensualService
    ) {
        abort_unless(auth()->user()->esResponsableDe($usuario), 403);

        $mes = (int) $request->input('mes', now()->month);
        $anio = (int) $request->input('anio', now()->year);

        $resumen = $resumenMensualService->calcular($usuario, $mes, $anio);

        $meses = [
            1 => 'Enero',
            2 => 'Febrero',
            3 => 'Marzo',
            4 => 'Abril',
            5 => 'Mayo',
            6 => 'Junio',
            7 => 'Julio',
            8 => 'Agosto',
            9 => 'Septiembre',
            10 => 'Octubre',
            11 => 'Noviembre',
            12 => 'Diciembre',
        ];

        $anios = range(now()->year - 2, now()->year + 1);

        // Paginación manual de las jornadas del trabajador
        $porPagina = (int) $request->input('por_pagina', 15);
        $porPagina = in_array($porPagina, [10, 15, 25, 50]) ? $porPagina : 15;

        $paginaActual = \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPage();

        $jornadasColeccion = collect($resumen['jornadas']);

        $itemsPagina = $jornadasColeccion
            ->slice(($paginaActual - 1) * $porPagina, $porPagina)
            ->values();

        $jornadasPaginadas = new \Illuminate\Pagination\LengthAwarePaginator(
            $itemsPagina,
            $jornadasColeccion->count(),
            $porPagina,
            $paginaActual,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        $resumen['jornadas'] = $jornadasPaginadas;

        return view('admin.resumen-mensual.detalle', compact(
            'usuario',
            'resumen',
            'mes',
            'anio',
            'meses',
            'anios',
            'porPagina'
        ));
    }

    public function edit(Fichaje $fichaje)
    {
        $fichaje->load(['user', 'user.sede', 'user.departamento']);
        abort_unless(auth()->user()->esResponsableDe($fichaje->user), 403);
        $fichaje->load(['user', 'user.sede', 'user.departamento']);

        return view('admin.fichajes.edit', compact('fichaje'));
    }

    public function update(Request $request, Fichaje $fichaje)
    {
        $fichaje->load(['user', 'user.sede', 'user.departamento']);
        abort_unless(auth()->user()->esResponsableDe($fichaje->user), 403);
        $request->validate([
            'tipo' => ['required', 'in:entrada,salida,pausa_inicio,pausa_fin'],
            'fecha' => ['required', 'date'],
            'hora' => ['required', 'date_format:H:i'],
            'estado' => ['required', 'in:valido,modificado,anulado'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
        ]);

        $valorAnterior = $fichaje->toArray();

        $fichaje->update([
            'tipo' => $request->tipo,
            'fecha' => $request->fecha,
            'hora' => $request->hora,
            'estado' => $request->estado,
            'observaciones' => $request->observaciones,
        ]);

        AuditoriaFichaje::create([
            'fichaje_id' => $fichaje->id,
            'user_id' => Auth::id(),
            'accion' => 'modificado',
            'valor_anterior' => $valorAnterior,
            'valor_nuevo' => $fichaje->fresh()->toArray(),
            'ip' => $request->ip(),
            'dispositivo' => $request->userAgent(),
        ]);

        return redirect($request->input('volver', route('admin.fichajes.index')))
            ->with('success', 'Fichaje actualizado correctamente.');
    }

    public function anular(Request $request, Fichaje $fichaje)
    {
        $fichaje->load(['user', 'user.sede', 'user.departamento']);
        abort_unless(auth()->user()->esResponsableDe($fichaje->user), 403);
        if ($fichaje->estado === 'anulado') {
            return back()->with('error', 'Este fichaje ya está anulado.');
        }

        $valorAnterior = $fichaje->toArray();

        $observaciones = trim(($fichaje->observaciones ?? '') . "\nAnulado manualmente por administración.");

        $fichaje->update([
            'estado' => 'anulado',
            'observaciones' => $observaciones,
        ]);

        AuditoriaFichaje::create([
            'fichaje_id' => $fichaje->id,
            'user_id' => Auth::id(),
            'accion' => 'anulado',
            'valor_anterior' => $valorAnterior,
            'valor_nuevo' => $fichaje->fresh()->toArray(),
            'ip' => $request->ip(),
            'dispositivo' => $request->userAgent(),
        ]);

        return back()->with('success', 'Fichaje anulado correctamente.');
    }

    public function auditoria(Fichaje $fichaje)
    {
        $fichaje->load(['user', 'user.sede', 'user.departamento']);
        abort_unless(auth()->user()->esResponsableDe($fichaje->user), 403);
        $fichaje->load(['user', 'user.sede', 'user.departamento']);

        $auditorias = AuditoriaFichaje::with('user')
            ->where('fichaje_id', $fichaje->id)
            ->orderByDesc('created_at')
            ->paginate(20);

        return view('admin.fichajes.auditoria', compact('fichaje', 'auditorias'));
    }
}
