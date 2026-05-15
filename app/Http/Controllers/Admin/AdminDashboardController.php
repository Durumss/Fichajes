<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Fichaje;
use App\Models\SolicitudCorreccionFichaje;
use App\Services\ResumenJornadaService;
use App\Services\ResumenMensualService;
use Illuminate\Http\Request;

class AdminDashboardController extends Controller
{
    public function index(
        ResumenJornadaService $resumenJornadaService,
        ResumenMensualService $resumenMensualService
    ) {
        $hoy = now()->toDateString();
        $mes = now()->month;
        $anio = now()->year;

        $usuariosActivos = User::where('activo', true)->count();

        $usuarios = User::with(['sede', 'departamento'])
            ->where('activo', true)
            ->orderBy('name')
            ->get();

        $trabajandoAhora = 0;
        $enPausaAhora = 0;
        $jornadasConIncidenciasHoy = 0;
        $jornadasFinalizadasHoy = 0;
        $totalTrabajadoHoySegundos = 0;
        $totalPausasHoySegundos = 0;

        $actividadHoy = collect();

        foreach ($usuarios as $usuario) {
            $resumen = $resumenJornadaService->calcular($usuario, $hoy);

            if ($resumen['estado'] === 'sin_fichajes') {
                continue;
            }

            if ($resumen['estado'] === 'trabajando') {
                $trabajandoAhora++;
            }

            if ($resumen['estado'] === 'en_pausa') {
                $enPausaAhora++;
            }

            if ($resumen['estado'] === 'finalizada') {
                $jornadasFinalizadasHoy++;
            }

            if ($resumen['tiene_incidencias']) {
                $jornadasConIncidenciasHoy++;
            }

            $totalTrabajadoHoySegundos += $resumen['total_trabajado_segundos'];
            $totalPausasHoySegundos += $resumen['total_pausa_segundos'];

            $actividadHoy->push([
                'usuario' => $usuario,
                'resumen' => $resumen,
            ]);
        }

        $solicitudesPendientes = SolicitudCorreccionFichaje::where('estado', 'pendiente')->count();

        $horasExtraMesSegundos = 0;
        $jornadasIncompletasMes = 0;
        $jornadasConIncidenciasMes = 0;

        foreach ($usuarios as $usuario) {
            $resumenMensual = $resumenMensualService->calcular($usuario, $mes, $anio);

            if ($resumenMensual['diferencia_segundos'] > 0) {
                $horasExtraMesSegundos += $resumenMensual['diferencia_segundos'];
            }

            $jornadasIncompletasMes += $resumenMensual['dias_incompletos'];
            $jornadasConIncidenciasMes += $resumenMensual['dias_con_incidencias'];
        }

        return view('admin.dashboard.index', [
            'usuariosActivos' => $usuariosActivos,
            'trabajandoAhora' => $trabajandoAhora,
            'enPausaAhora' => $enPausaAhora,
            'jornadasFinalizadasHoy' => $jornadasFinalizadasHoy,
            'jornadasConIncidenciasHoy' => $jornadasConIncidenciasHoy,
            'solicitudesPendientes' => $solicitudesPendientes,
            'totalTrabajadoHoy' => $this->formatearSegundos($totalTrabajadoHoySegundos),
            'totalPausasHoy' => $this->formatearSegundos($totalPausasHoySegundos),
            'horasExtraMes' => $this->formatearSegundos($horasExtraMesSegundos),
            'jornadasIncompletasMes' => $jornadasIncompletasMes,
            'jornadasConIncidenciasMes' => $jornadasConIncidenciasMes,
            'actividadHoy' => $actividadHoy,
            'mes' => $mes,
            'anio' => $anio,
        ]);
    }

    private function formatearSegundos(int $segundos): string
    {
        $horas = floor($segundos / 3600);
        $minutos = floor(($segundos % 3600) / 60);
        $segundosRestantes = $segundos % 60;

        return sprintf('%02d:%02d:%02d', $horas, $minutos, $segundosRestantes);
    }
}