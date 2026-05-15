<?php

namespace App\Services;

use App\Models\Ausencia;
use App\Models\Festivo;
use App\Models\Fichaje;
use App\Models\Horario;
use App\Models\User;
use Carbon\Carbon;

class ResumenJornadaService
{
    public function calcular(User $user, string $fecha): array
    {
        $fichajes = Fichaje::where('user_id', $user->id)
            ->whereDate('fecha', $fecha)
            ->where('estado', '!=', 'anulado')
            ->orderBy('hora')
            ->get();

        $entradaInicial = null;
        $salidaFinal = null;

        $totalTrabajadoSegundos = 0;
        $totalPausaSegundos = 0;
        $totalJornadaSegundos = 0;

        $inicioTrabajo = null;
        $inicioPausa = null;

        foreach ($fichajes as $fichaje) {
            $momento = Carbon::parse($fichaje->fecha->format('Y-m-d') . ' ' . $fichaje->hora);

            if ($fichaje->tipo === 'entrada') {
                if (!$entradaInicial) {
                    $entradaInicial = $momento;
                }

                $inicioTrabajo = $momento;
            }

            if ($fichaje->tipo === 'pausa_inicio') {
                if ($inicioTrabajo) {
                    $totalTrabajadoSegundos += $inicioTrabajo->diffInSeconds($momento);
                    $inicioTrabajo = null;
                }

                $inicioPausa = $momento;
            }

            if ($fichaje->tipo === 'pausa_fin') {
                if ($inicioPausa) {
                    $totalPausaSegundos += $inicioPausa->diffInSeconds($momento);
                    $inicioPausa = null;
                }

                $inicioTrabajo = $momento;
            }

            if ($fichaje->tipo === 'salida') {
                if ($inicioTrabajo) {
                    $totalTrabajadoSegundos += $inicioTrabajo->diffInSeconds($momento);
                    $inicioTrabajo = null;
                }

                $salidaFinal = $momento;
            }
        }

        $estado = $this->determinarEstado($fichajes);

        $esHoy = Carbon::parse($fecha)->isSameDay(now());
        $ahora = now();

        if ($esHoy && $inicioTrabajo && $estado === 'trabajando') {
            $totalTrabajadoSegundos += $inicioTrabajo->diffInSeconds($ahora);
        }

        if ($esHoy && $inicioPausa && $estado === 'en_pausa') {
            $totalPausaSegundos += $inicioPausa->diffInSeconds($ahora);
        }

        if ($entradaInicial && $salidaFinal) {
            $totalJornadaSegundos = $entradaInicial->diffInSeconds($salidaFinal);
        } elseif ($esHoy && $entradaInicial) {
            $totalJornadaSegundos = $entradaInicial->diffInSeconds($ahora);
        }

        $horario = $this->obtenerHorarioDelDia($user, $fecha);

        $festivos = $this->obtenerFestivosDelDia($user, $fecha);
        $esFestivo = $festivos->isNotEmpty();

        $ausencias = $this->obtenerAusenciasDelDia($user, $fecha);

        $ausenciaNoLaborable = $ausencias->first(function ($ausencia) {
            return in_array($ausencia->tipo, [
                'vacaciones',
                'baja_medica',
                'permiso_retribuido',
                'asunto_propio',
                'ausencia_justificada',
            ]);
        });

        $teletrabajo = $ausencias->firstWhere('tipo', 'teletrabajo');

        $esAusenciaAprobada = $ausenciaNoLaborable !== null;
        $esTeletrabajo = $teletrabajo !== null;

        if ($esAusenciaAprobada && $fichajes->isEmpty()) {
            $estado = 'ausencia_aprobada';
        }

        $segundosPrevistos = ($esFestivo || $esAusenciaAprobada)
            ? 0
            : $this->calcularSegundosPrevistos($horario, $fecha);

        $diferenciaSegundos = $totalTrabajadoSegundos - $segundosPrevistos;

        $estadoHorario = $this->determinarEstadoHorario(
            $segundosPrevistos,
            $totalTrabajadoSegundos,
            $estado,
            $esFestivo,
            $esAusenciaAprobada,
            $esTeletrabajo
        );

        $incidencias = $this->detectarIncidencias($fichajes, $estado, $fecha);

        return [
            'fecha' => $fecha,

            'entrada_inicial' => $entradaInicial,
            'salida_final' => $salidaFinal,

            'total_trabajado_segundos' => $totalTrabajadoSegundos,
            'total_pausa_segundos' => $totalPausaSegundos,
            'total_jornada_segundos' => $totalJornadaSegundos,

            'total_trabajado' => $this->formatearSegundos($totalTrabajadoSegundos),
            'total_pausa' => $this->formatearSegundos($totalPausaSegundos),
            'total_jornada' => $this->formatearSegundos($totalJornadaSegundos),

            'horario' => $horario,

            'festivos' => $festivos,
            'es_festivo' => $esFestivo,
            'nombre_festivo' => $festivos->pluck('nombre')->implode(', '),

            'ausencias' => $ausencias,
            'es_ausencia_aprobada' => $esAusenciaAprobada,
            'es_teletrabajo' => $esTeletrabajo,
            'nombre_ausencia' => $ausenciaNoLaborable
                ? ucfirst(str_replace('_', ' ', $ausenciaNoLaborable->tipo))
                : ($teletrabajo ? 'Teletrabajo' : ''),

            'previsto_segundos' => $segundosPrevistos,
            'previsto' => $this->formatearSegundos($segundosPrevistos),
            'diferencia_segundos' => $diferenciaSegundos,
            'diferencia' => $this->formatearSegundosConSigno($diferenciaSegundos),
            'estado_horario' => $estadoHorario,

            'incidencias' => $incidencias,
            'tiene_incidencias' => count($incidencias) > 0,

            'estado' => $estado,
            'fichajes' => $fichajes,
        ];
    }

    private function obtenerHorarioDelDia(User $user, string $fecha): ?Horario
    {
        $diaSemana = Carbon::parse($fecha)->dayOfWeekIso;

        return Horario::where('user_id', $user->id)
            ->where('dia_semana', $diaSemana)
            ->where('activo', true)
            ->first();
    }

    private function calcularSegundosPrevistos(?Horario $horario, string $fecha): int
    {
        if (!$horario || !$horario->hora_entrada || !$horario->hora_salida) {
            return 0;
        }

        $entrada = Carbon::parse($fecha . ' ' . $horario->hora_entrada);
        $salida = Carbon::parse($fecha . ' ' . $horario->hora_salida);

        if ($salida->lessThanOrEqualTo($entrada)) {
            return 0;
        }

        $segundos = $entrada->diffInSeconds($salida);
        $segundos -= ((int) $horario->descanso_minutos * 60);

        return max(0, $segundos);
    }

    private function determinarEstado($fichajes): string
    {
        if ($fichajes->isEmpty()) {
            return 'sin_fichajes';
        }

        $ultimo = $fichajes->last();

        return match ($ultimo->tipo) {
            'entrada', 'pausa_fin' => 'trabajando',
            'pausa_inicio' => 'en_pausa',
            'salida' => 'finalizada',
            default => 'desconocido',
        };
    }

    private function determinarEstadoHorario(
        int $segundosPrevistos,
        int $segundosTrabajados,
        string $estadoJornada,
        bool $esFestivo = false,
        bool $esAusenciaAprobada = false,
        bool $esTeletrabajo = false
    ): string {
        if ($esAusenciaAprobada) {
            if ($segundosTrabajados > 0) {
                return 'ausencia_trabajada';
            }

            return 'ausencia_aprobada';
        }

        if ($esFestivo) {
            if ($segundosTrabajados > 0) {
                return 'festivo_trabajado';
            }

            return 'festivo';
        }

        if ($esTeletrabajo && $segundosTrabajados > 0) {
            return 'teletrabajo';
        }

        if ($segundosPrevistos === 0) {
            return 'sin_horario';
        }

        if (in_array($estadoJornada, ['trabajando', 'en_pausa'])) {
            return 'en_curso';
        }

        $diferencia = $segundosTrabajados - $segundosPrevistos;

        if ($diferencia >= 900) {
            return 'horas_extra';
        }

        if ($diferencia <= -900) {
            return 'incompleta';
        }

        return 'completa';
    }

    private function detectarIncidencias($fichajes, string $estadoJornada, string $fecha): array
    {
        $incidencias = [];

        if ($fichajes->isEmpty()) {
            return $incidencias;
        }

        $esHoy = Carbon::parse($fecha)->isSameDay(now());

        $estadoEsperado = 'sin_entrada';
        $ultimoTipo = null;
        $ultimoHora = null;

        foreach ($fichajes as $fichaje) {
            $tipo = $fichaje->tipo;
            $hora = $fichaje->hora;

            if ($ultimoTipo === $tipo) {
                $incidencias[] = 'Fichaje duplicado consecutivo: ' . $this->traducirTipoFichaje($tipo);
            }

            if ($ultimoHora === $hora) {
                $incidencias[] = 'Hay varios fichajes con la misma hora';
            }

            if ($estadoEsperado === 'sin_entrada') {
                if ($tipo !== 'entrada') {
                    $incidencias[] = 'La jornada no empieza con una entrada';
                }

                if ($tipo === 'entrada') {
                    $estadoEsperado = 'trabajando';
                }
            } elseif ($estadoEsperado === 'trabajando') {
                if ($tipo === 'entrada') {
                    $incidencias[] = 'Entrada registrada cuando ya había una entrada activa';
                }

                if ($tipo === 'pausa_inicio') {
                    $estadoEsperado = 'en_pausa';
                }

                if ($tipo === 'salida') {
                    $estadoEsperado = 'finalizada';
                }

                if ($tipo === 'pausa_fin') {
                    $incidencias[] = 'Fin de pausa sin pausa iniciada';
                }
            } elseif ($estadoEsperado === 'en_pausa') {
                if ($tipo === 'pausa_inicio') {
                    $incidencias[] = 'Inicio de pausa registrado cuando ya había una pausa abierta';
                }

                if ($tipo === 'salida') {
                    $incidencias[] = 'Salida registrada mientras la pausa estaba abierta';
                    $estadoEsperado = 'finalizada';
                }

                if ($tipo === 'entrada') {
                    $incidencias[] = 'Entrada registrada mientras la pausa estaba abierta';
                    $estadoEsperado = 'trabajando';
                }

                if ($tipo === 'pausa_fin') {
                    $estadoEsperado = 'trabajando';
                }
            } elseif ($estadoEsperado === 'finalizada') {
                $incidencias[] = 'Hay fichajes después de la salida final';
            }

            $ultimoTipo = $tipo;
            $ultimoHora = $hora;
        }

        if ($estadoEsperado === 'trabajando') {
            if (!$esHoy) {
                $incidencias[] = 'Entrada sin salida';
            }
        }

        if ($estadoEsperado === 'en_pausa') {
            if ($esHoy) {
                $incidencias[] = 'Pausa abierta';
            } else {
                $incidencias[] = 'Pausa sin cerrar';
            }
        }

        return array_values(array_unique($incidencias));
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

    private function traducirTipoFichaje(string $tipo): string
    {
        return match ($tipo) {
            'entrada' => 'Entrada',
            'salida' => 'Salida',
            'pausa_inicio' => 'Inicio pausa',
            'pausa_fin' => 'Fin pausa',
            default => ucfirst(str_replace('_', ' ', $tipo)),
        };
    }

    private function obtenerFestivosDelDia(User $user, string $fecha)
    {
        return Festivo::whereDate('fecha', $fecha)
            ->where('activo', true)
            ->where(function ($query) use ($user) {
                $query->whereNull('sede_id');

                if ($user->sede_id) {
                    $query->orWhere('sede_id', $user->sede_id);
                }
            })
            ->orderByRaw('CASE WHEN sede_id IS NULL THEN 1 ELSE 0 END')
            ->orderBy('tipo')
            ->get();
    }

    private function obtenerAusenciasDelDia(User $user, string $fecha)
    {
        return Ausencia::where('user_id', $user->id)
            ->where('estado', 'aprobada')
            ->whereDate('fecha_inicio', '<=', $fecha)
            ->whereDate('fecha_fin', '>=', $fecha)
            ->orderBy('fecha_inicio')
            ->get();
    }
}