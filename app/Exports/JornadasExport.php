<?php

namespace App\Exports;

use App\Models\User;
use App\Services\ResumenJornadaService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class JornadasExport implements FromCollection, WithHeadings
{
    protected array $filtros;

    public function __construct(array $filtros = [])
    {
        $this->filtros = $filtros;
    }

    public function collection(): Collection
    {
        $resumenJornadaService = app(ResumenJornadaService::class);

        $fechaDesde = !empty($this->filtros['fecha_desde'])
            ? Carbon::parse($this->filtros['fecha_desde'])->toDateString()
            : now()->startOfMonth()->toDateString();

        $fechaHasta = !empty($this->filtros['fecha_hasta'])
            ? Carbon::parse($this->filtros['fecha_hasta'])->toDateString()
            : now()->toDateString();

        $usuariosQuery = User::with(['sede', 'departamento'])
            ->where('activo', true)
            ->orderBy('name')
            ->orderBy('apellidos');

        if (!empty($this->filtros['buscar'])) {
            $buscar = $this->filtros['buscar'];

            $usuariosQuery->where(function ($q) use ($buscar) {
                $q->where('name', 'like', "%{$buscar}%")
                    ->orWhere('apellidos', 'like', "%{$buscar}%")
                    ->orWhere('email', 'like', "%{$buscar}%")
                    ->orWhere('dni', 'like', "%{$buscar}%");
            });
        }

        if (!empty($this->filtros['sede_id'])) {
            $usuariosQuery->where('sede_id', $this->filtros['sede_id']);
        }

        if (!empty($this->filtros['departamento_id'])) {
            $usuariosQuery->where('departamento_id', $this->filtros['departamento_id']);
        }

        $usuarios = $usuariosQuery->get();
        $periodo = CarbonPeriod::create($fechaDesde, $fechaHasta);

        $filas = collect();

        $filtroRevision = $this->filtros['revision'] ?? null;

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

                $filas->push([
                    'usuario' => trim($usuario->name . ' ' . $usuario->apellidos),
                    'email' => $usuario->email,
                    'dni' => $usuario->dni,
                    'sede' => $usuario->sede?->nombre ?? '',
                    'departamento' => $usuario->departamento?->nombre ?? '',
                    'fecha' => Carbon::parse($fecha)->format('d/m/Y'),
                    'entrada' => $resumen['entrada_inicial']
                        ? $resumen['entrada_inicial']->format('H:i:s')
                        : '',
                    'salida' => $resumen['salida_final']
                        ? $resumen['salida_final']->format('H:i:s')
                        : '',
                    'tiempo_trabajado' => $resumen['total_trabajado'],
                    'tiempo_pausa' => $resumen['total_pausa'],
                    'jornada_total' => $resumen['total_jornada'],
                    'horas_previstas' => $resumen['previsto'],
                    'diferencia' => $resumen['diferencia'],
                    'estado_horario' => $this->traducirEstadoHorario($resumen['estado_horario']),
                    'festivo' => $resumen['nombre_festivo'] ?: '',
                    'ausencia' => $resumen['nombre_ausencia'] ?: '',
                    'incidencias' => $resumen['tiene_incidencias']
                        ? implode(' | ', $resumen['incidencias'])
                        : 'Sin incidencias',
                    'estado' => $this->traducirEstado($resumen['estado']),
                ]);
            }
        }

        return $filas;
    }

    public function headings(): array
    {
        return [
            'Usuario',
            'Email',
            'DNI',
            'Sede',
            'Departamento',
            'Fecha',
            'Entrada',
            'Salida',
            'Tiempo trabajado',
            'Tiempo en pausa',
            'Jornada total',
            'Horas previstas',
            'Diferencia',
            'Estado horario',
            'Festivo',
            'Incidencias',
            'Ausencia',
            'Estado',
        ];
    }

    private function traducirEstado(string $estado): string
    {
        return match ($estado) {
            'trabajando' => 'Trabajando',
            'en_pausa' => 'En pausa',
            'finalizada' => 'Finalizada',
            'sin_fichajes' => 'Sin fichajes',
            default => 'Desconocido',
        };
    }

    private function traducirEstadoHorario(string $estado): string
    {
        return match ($estado) {
            'sin_horario' => 'Sin horario',
            'en_curso' => 'En curso',
            'completa' => 'Completa',
            'incompleta' => 'Incompleta',
            'horas_extra' => 'Horas extra',
            'festivo' => 'Festivo',
            'festivo_trabajado' => 'Festivo trabajado',
            'ausencia_aprobada' => 'Ausencia aprobada',
            'ausencia_trabajada' => 'Ausencia trabajada',
            'teletrabajo' => 'Teletrabajo',
            default => 'Desconocido',
        };
    }
}
