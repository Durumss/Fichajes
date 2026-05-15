<?php

namespace App\Http\Controllers;

use App\Models\Fichaje;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Services\ResumenJornadaService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Pagination\LengthAwarePaginator;

class FichajeController extends Controller
{
    public function index(ResumenJornadaService $resumenJornadaService)
    {
        $user = Auth::user();
        $hoy = now()->toDateString();

        $resumenJornada = $resumenJornadaService->calcular($user, $hoy);

        $fichajesHoy = $resumenJornada['fichajes'];
        $ultimoFichaje = $fichajesHoy->last();

        $estadoActual = match ($resumenJornada['estado']) {
            'sin_fichajes' => 'sin_entrada',
            'trabajando' => 'trabajando',
            'en_pausa' => 'en_pausa',
            'finalizada' => 'jornada_finalizada',
            default => 'sin_entrada',
        };

        $totalTrabajado = $resumenJornada['total_trabajado'];

        return view('fichajes.index', compact(
            'fichajesHoy',
            'ultimoFichaje',
            'estadoActual',
            'totalTrabajado',
            'resumenJornada'
        ));
    }

    public function entrada(Request $request)
    {
        $user = Auth::user();
        $hoy = now()->toDateString();

        $ultimoFichaje = Fichaje::where('user_id', $user->id)
            ->where('fecha', $hoy)
            ->orderByDesc('hora')
            ->first();

        if ($ultimoFichaje && in_array($ultimoFichaje->tipo, ['entrada', 'pausa_fin'])) {
            return back()->with('error', 'Ya tienes una entrada activa. Debes fichar salida antes de volver a entrar.');
        }

        if ($ultimoFichaje && $ultimoFichaje->tipo === 'salida') {
            return back()->with('error', 'Tu jornada ya está finalizada para hoy.');
        }

        Fichaje::create([
            'user_id' => $user->id,
            'tipo' => 'entrada',
            'fecha' => now()->toDateString(),
            'hora' => now()->format('H:i:s'),
            'ip' => $request->ip(),
            'dispositivo' => $request->userAgent(),
            'estado' => 'valido',
        ]);

        return back()->with('success', 'Entrada registrada correctamente.');
    }

    public function salida(Request $request)
    {
        $user = Auth::user();
        $hoy = now()->toDateString();

        $ultimoFichaje = Fichaje::where('user_id', $user->id)
            ->whereDate('fecha', $hoy)
            ->orderByDesc('fecha')
            ->orderByDesc('hora')
            ->first();

        if (!$ultimoFichaje) {
            return back()->with('error', 'No puedes fichar salida sin haber fichado entrada.');
        }

        if ($ultimoFichaje->tipo === 'salida') {
            return back()->with('error', 'Ya has fichado salida hoy.');
        }

        if ($ultimoFichaje->tipo === 'pausa_inicio') {
            return back()->with('error', 'No puedes fichar salida mientras estás en pausa. Primero finaliza la pausa.');
        }

        if (!in_array($ultimoFichaje->tipo, ['entrada', 'pausa_fin'])) {
            return back()->with('error', 'El último fichaje no permite registrar una salida.');
        }

        Fichaje::create([
            'user_id' => $user->id,
            'tipo' => 'salida',
            'fecha' => now()->toDateString(),
            'hora' => now()->format('H:i:s'),
            'ip' => $request->ip(),
            'dispositivo' => $request->userAgent(),
            'estado' => 'valido',
        ]);

        return back()->with('success', 'Salida registrada correctamente.');
    }
    public function pausaInicio(Request $request)
    {
        $user = Auth::user();
        $hoy = now()->toDateString();

        $ultimoFichaje = Fichaje::where('user_id', $user->id)
            ->whereDate('fecha', $hoy)
            ->orderByDesc('fecha')
            ->orderByDesc('hora')
            ->first();

        if (!$ultimoFichaje) {
            return back()->with('error', 'No puedes iniciar una pausa sin haber fichado entrada.');
        }

        if ($ultimoFichaje->tipo === 'salida') {
            return back()->with('error', 'Tu jornada ya está finalizada. No puedes iniciar una pausa.');
        }

        if ($ultimoFichaje->tipo === 'pausa_inicio') {
            return back()->with('error', 'Ya tienes una pausa iniciada.');
        }

        if (!in_array($ultimoFichaje->tipo, ['entrada', 'pausa_fin'])) {
            return back()->with('error', 'El último fichaje no permite iniciar una pausa.');
        }

        Fichaje::create([
            'user_id' => $user->id,
            'tipo' => 'pausa_inicio',
            'fecha' => now()->toDateString(),
            'hora' => now()->format('H:i:s'),
            'ip' => $request->ip(),
            'dispositivo' => $request->userAgent(),
            'estado' => 'valido',
        ]);

        return back()->with('success', 'Pausa iniciada correctamente.');
    }
    public function pausaFin(Request $request)
    {
        $user = Auth::user();
        $hoy = now()->toDateString();

        $ultimoFichaje = Fichaje::where('user_id', $user->id)
            ->whereDate('fecha', $hoy)
            ->orderByDesc('fecha')
            ->orderByDesc('hora')
            ->first();

        if (!$ultimoFichaje) {
            return back()->with('error', 'No puedes finalizar una pausa si no hay fichajes hoy.');
        }

        if ($ultimoFichaje->tipo !== 'pausa_inicio') {
            return back()->with('error', 'No tienes ninguna pausa iniciada.');
        }

        Fichaje::create([
            'user_id' => $user->id,
            'tipo' => 'pausa_fin',
            'fecha' => now()->toDateString(),
            'hora' => now()->format('H:i:s'),
            'ip' => $request->ip(),
            'dispositivo' => $request->userAgent(),
            'estado' => 'valido',
        ]);

        return back()->with('success', 'Pausa finalizada correctamente.');
    }

    public function misJornadas(Request $request, ResumenJornadaService $resumenJornadaService)
    {
        $user = Auth::user();

        $fechaDesde = $request->filled('fecha_desde')
            ? Carbon::parse($request->fecha_desde)->toDateString()
            : now()->startOfMonth()->toDateString();

        $fechaHasta = $request->filled('fecha_hasta')
            ? Carbon::parse($request->fecha_hasta)->toDateString()
            : now()->toDateString();

        $periodo = CarbonPeriod::create($fechaDesde, $fechaHasta);

        $jornadas = collect();

        foreach ($periodo as $fecha) {
            $resumen = $resumenJornadaService->calcular($user, $fecha->toDateString());

            if ($resumen['estado'] === 'sin_fichajes') {
                continue;
            }

            $jornadas->push([
                'fecha' => $fecha->toDateString(),
                'resumen' => $resumen,
            ]);
        }

        // Paginación manual de la colección calculada
        $porPagina = (int) $request->input('por_pagina', 15);
        $porPagina = in_array($porPagina, [10, 15, 25, 50]) ? $porPagina : 15;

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

        return view('fichajes.mis-jornadas', [
            'jornadas' => $jornadasPaginadas,
            'totalJornadas' => $jornadas->count(),
            'fechaDesde' => $fechaDesde,
            'fechaHasta' => $fechaHasta,
            'porPagina' => $porPagina,
        ]);
    }
}
