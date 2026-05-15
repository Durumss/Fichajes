<?php

namespace App\Exports;

use App\Models\User;
use App\Services\ResumenMensualService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class ResumenMensualExport implements FromCollection, WithHeadings
{
    protected array $filtros;

    public function __construct(array $filtros = [])
    {
        $this->filtros = $filtros;
    }

    public function collection(): Collection
    {
        $resumenMensualService = app(ResumenMensualService::class);

        $mes = (int) ($this->filtros['mes'] ?? now()->month);
        $anio = (int) ($this->filtros['anio'] ?? now()->year);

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

        $filas = collect();

        foreach ($usuariosQuery->get() as $usuario) {
            $resumen = $resumenMensualService->calcular($usuario, $mes, $anio);

            if ($resumen['dias_trabajados'] === 0) {
                continue;
            }

            $filas->push([
                'usuario' => trim($usuario->name . ' ' . $usuario->apellidos),
                'email' => $usuario->email,
                'dni' => $usuario->dni,
                'sede' => $usuario->sede?->nombre ?? '',
                'departamento' => $usuario->departamento?->nombre ?? '',
                'mes' => $this->nombreMes($mes),
                'anio' => $anio,
                'dias_trabajados' => $resumen['dias_trabajados'],
                'horas_previstas' => $resumen['total_previsto'],
                'horas_trabajadas' => $resumen['total_trabajado'],
                'pausas' => $resumen['total_pausa'],
                'jornada_total' => $resumen['total_jornada'],
                'diferencia' => $resumen['diferencia'],
                'jornadas_completas' => $resumen['dias_completos'],
                'jornadas_incompletas' => $resumen['dias_incompletos'],
                'dias_horas_extra' => $resumen['dias_horas_extra'],
                'dias_con_incidencias' => $resumen['dias_con_incidencias'],
            ]);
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
            'Mes',
            'Año',
            'Días trabajados',
            'Horas previstas',
            'Horas trabajadas',
            'Pausas',
            'Jornada total',
            'Diferencia',
            'Jornadas completas',
            'Jornadas incompletas',
            'Días con horas extra',
            'Días con incidencias',
        ];
    }

    private function nombreMes(int $mes): string
    {
        return [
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
        ][$mes] ?? 'Mes desconocido';
    }
}