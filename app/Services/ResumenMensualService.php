<?php

namespace App\Services;

use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class ResumenMensualService
{
    public function calcular(User $user, int $mes, int $anio): array
    {
        $inicioMes = Carbon::create($anio, $mes, 1)->startOfMonth();
        $finMes = Carbon::create($anio, $mes, 1)->endOfMonth();

        $resumenJornadaService = app(ResumenJornadaService::class);

        $totalPrevistoSegundos = 0;
        $totalTrabajadoSegundos = 0;
        $totalPausaSegundos = 0;
        $totalJornadaSegundos = 0;

        $diasTrabajados = 0;
        $diasCompletos = 0;
        $diasIncompletos = 0;
        $diasHorasExtra = 0;
        $diasConIncidencias = 0;
        $diasFestivosTrabajados = 0;
        $diasAusenciaAprobada = 0;
        $diasAusenciaTrabajada = 0;
        $diasTeletrabajo = 0;

        $jornadas = [];

        foreach (CarbonPeriod::create($inicioMes, $finMes) as $fecha) {
            $resumen = $resumenJornadaService->calcular($user, $fecha->toDateString());

            if ($resumen['estado'] === 'sin_fichajes') {
                continue;
            }

            if ($resumen['total_trabajado_segundos'] > 0) {
                $diasTrabajados++;
            }

            $totalPrevistoSegundos += $resumen['previsto_segundos'];
            $totalTrabajadoSegundos += $resumen['total_trabajado_segundos'];
            $totalPausaSegundos += $resumen['total_pausa_segundos'];
            $totalJornadaSegundos += $resumen['total_jornada_segundos'];

            if ($resumen['estado_horario'] === 'completa') {
                $diasCompletos++;
            }

            if ($resumen['estado_horario'] === 'incompleta') {
                $diasIncompletos++;
            }

            if ($resumen['estado_horario'] === 'horas_extra') {
                $diasHorasExtra++;
            }

            if ($resumen['tiene_incidencias']) {
                $diasConIncidencias++;
            }

            if ($resumen['estado_horario'] === 'festivo_trabajado') {
                $diasFestivosTrabajados++;
            }

            if ($resumen['estado_horario'] === 'ausencia_aprobada') {
                $diasAusenciaAprobada++;
            }

            if ($resumen['estado_horario'] === 'ausencia_trabajada') {
                $diasAusenciaTrabajada++;
            }

            if ($resumen['estado_horario'] === 'teletrabajo') {
                $diasTeletrabajo++;
            }

            $jornadas[] = [
                'fecha' => $fecha->toDateString(),
                'resumen' => $resumen,
            ];
        }

        $diferenciaSegundos = $totalTrabajadoSegundos - $totalPrevistoSegundos;

        return [
            'user' => $user,
            'mes' => $mes,
            'anio' => $anio,

            'dias_trabajados' => $diasTrabajados,
            'dias_completos' => $diasCompletos,
            'dias_incompletos' => $diasIncompletos,
            'dias_horas_extra' => $diasHorasExtra,
            'dias_con_incidencias' => $diasConIncidencias,
            'dias_festivos_trabajados' => $diasFestivosTrabajados,
            'dias_ausencia_aprobada' => $diasAusenciaAprobada,
            'dias_ausencia_trabajada' => $diasAusenciaTrabajada,
            'dias_teletrabajo' => $diasTeletrabajo,

            'total_previsto_segundos' => $totalPrevistoSegundos,
            'total_trabajado_segundos' => $totalTrabajadoSegundos,
            'total_pausa_segundos' => $totalPausaSegundos,
            'total_jornada_segundos' => $totalJornadaSegundos,
            'diferencia_segundos' => $diferenciaSegundos,

            'total_previsto' => $this->formatearSegundos($totalPrevistoSegundos),
            'total_trabajado' => $this->formatearSegundos($totalTrabajadoSegundos),
            'total_pausa' => $this->formatearSegundos($totalPausaSegundos),
            'total_jornada' => $this->formatearSegundos($totalJornadaSegundos),
            'diferencia' => $this->formatearSegundosConSigno($diferenciaSegundos),

            'jornadas' => $jornadas,
        ];
    }

    private function formatearSegundos(int $segundos): string
    {
        $horas = floor($segundos / 3600);
        $minutos = floor(($segundos % 3600) / 60);
        $segundosRestantes = $segundos % 60;

        return sprintf('%02d:%02d:%02d', $horas, $minutos, $segundosRestantes);
    }

    private function formatearSegundosConSigno(int $segundos): string
    {
        $signo = $segundos >= 0 ? '+' : '-';
        $segundosAbs = abs($segundos);

        $horas = floor($segundosAbs / 3600);
        $minutos = floor(($segundosAbs % 3600) / 60);
        $segundosRestantes = $segundosAbs % 60;

        return sprintf('%s%02d:%02d:%02d', $signo, $horas, $minutos, $segundosRestantes);
    }
}