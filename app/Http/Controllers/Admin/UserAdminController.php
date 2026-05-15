<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Sede;
use App\Models\Departamento;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use App\Models\Horario;


class UserAdminController extends Controller
{
    public function index(Request $request)
    {
        $query = User::with(['sede', 'departamento', 'responsable'])
            ->visiblesPara(auth()->user())
            ->orderBy('name')
            ->orderBy('apellidos');

        if ($request->filled('buscar')) {
            $buscar = $request->buscar;

            $query->where(function ($q) use ($buscar) {
                $q->where('name', 'like', "%{$buscar}%")
                    ->orWhere('apellidos', 'like', "%{$buscar}%")
                    ->orWhere('email', 'like', "%{$buscar}%")
                    ->orWhere('dni', 'like', "%{$buscar}%");
            });
        }

        if ($request->filled('sede_id')) {
            $query->where('sede_id', $request->sede_id);
        }

        if ($request->filled('departamento_id')) {
            $query->where('departamento_id', $request->departamento_id);
        }

        if ($request->filled('activo')) {
            $query->where('activo', $request->activo);
        }

        $usuarios = $query->paginate(20)->withQueryString();

        $sedes = Sede::where('activa', true)->orderBy('nombre')->get();
        $departamentos = Departamento::where('activo', true)->orderBy('nombre')->get();

        return view('admin.usuarios.index', compact('usuarios', 'sedes', 'departamentos'));
    }

    public function create()
    {
        abort_unless(auth()->user()->hasRole('administrador'), 403);
        $sedes = Sede::where('activa', true)->orderBy('nombre')->get();
        $departamentos = Departamento::where('activo', true)->orderBy('nombre')->get();
        $responsables = User::role(['administrador', 'responsable'])
            ->where('activo', true)
            ->orderBy('name')
            ->orderBy('apellidos')
            ->get();
        $roles = Role::orderBy('name')->get();

        return view('admin.usuarios.create', compact('sedes', 'departamentos', 'roles', 'responsables'));
    }

    public function store(Request $request)
    {
        abort_unless(auth()->user()->hasRole('administrador'), 403);
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'apellidos' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'dni' => ['nullable', 'string', 'max:30'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'sede_id' => ['nullable', 'exists:sedes,id'],
            'departamento_id' => ['nullable', 'exists:departamentos,id'],
            'password' => ['required', 'string', 'min:6'],
            'rol' => ['required', 'exists:roles,name'],
            'responsable_id' => ['nullable', 'exists:users,id'],
            'activo' => ['required', 'boolean'],
        ]);

        $usuario = User::create([
            'name' => $request->name,
            'apellidos' => $request->apellidos,
            'email' => $request->email,
            'dni' => $request->dni,
            'telefono' => $request->telefono,
            'sede_id' => $request->sede_id,
            'departamento_id' => $request->departamento_id,
            'password' => Hash::make($request->password),
            'responsable_id' => $request->responsable_id,
            'activo' => $request->activo,
        ]);

        $usuario->syncRoles([$request->rol]);

        return redirect()
            ->route('admin.usuarios.index')
            ->with('success', 'Usuario creado correctamente.');
    }

    public function edit(User $usuario)
    {
        abort_unless(auth()->user()->esResponsableDe($usuario), 403);
        $sedes = Sede::where('activa', true)->orderBy('nombre')->get();
        $departamentos = Departamento::where('activo', true)->orderBy('nombre')->get();
        $responsables = User::role(['administrador', 'responsable'])
            ->where('activo', true)
            ->where('id', '!=', $usuario->id)
            ->orderBy('name')
            ->orderBy('apellidos')
            ->get();
        $roles = Role::orderBy('name')->get();

        return view('admin.usuarios.edit', compact('usuario', 'sedes', 'departamentos', 'roles', 'responsables'));
    }

    public function update(Request $request, User $usuario)
    {
        abort_unless(auth()->user()->esResponsableDe($usuario), 403);
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'apellidos' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,' . $usuario->id],
            'dni' => ['nullable', 'string', 'max:30'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'sede_id' => ['nullable', 'exists:sedes,id'],
            'departamento_id' => ['nullable', 'exists:departamentos,id'],
            'password' => ['nullable', 'string', 'min:6'],
            'rol' => ['required', 'exists:roles,name'],
            'responsable_id' => ['nullable', 'exists:users,id', 'not_in:' . $usuario->id],
            'activo' => ['required', 'boolean'],
        ]);

        $datos = [
            'name' => $request->name,
            'apellidos' => $request->apellidos,
            'email' => $request->email,
            'dni' => $request->dni,
            'telefono' => $request->telefono,
            'sede_id' => $request->sede_id,
            'departamento_id' => $request->departamento_id,
            'responsable_id' => $request->responsable_id,
            'activo' => $request->activo,
        ];

        if ($request->filled('password')) {
            $datos['password'] = Hash::make($request->password);
        }

        $usuario->update($datos);
        $usuario->syncRoles([$request->rol]);

        return redirect($request->input('volver', route('admin.usuarios.index')))
            ->with('success', 'Usuario actualizado correctamente.');
    }

    public function horarios(User $usuario)
    {
        $horarios = Horario::where('user_id', $usuario->id)
            ->get()
            ->keyBy('dia_semana');

        $diasSemana = [
            1 => 'Lunes',
            2 => 'Martes',
            3 => 'Miércoles',
            4 => 'Jueves',
            5 => 'Viernes',
            6 => 'Sábado',
            7 => 'Domingo',
        ];

        return view('admin.usuarios.horarios', compact(
            'usuario',
            'horarios',
            'diasSemana'
        ));
    }

    public function actualizarHorarios(Request $request, User $usuario)
    {
        $request->validate([
            'horarios' => ['array'],
            'horarios.*.activo' => ['nullable'],
            'horarios.*.hora_entrada' => ['nullable', 'date_format:H:i'],
            'horarios.*.hora_salida' => ['nullable', 'date_format:H:i'],
            'horarios.*.descanso_minutos' => ['nullable', 'integer', 'min:0', 'max:480'],
        ]);

        foreach (range(1, 7) as $dia) {
            $datosDia = $request->input("horarios.$dia", []);

            $activo = isset($datosDia['activo']);

            Horario::updateOrCreate(
                [
                    'user_id' => $usuario->id,
                    'dia_semana' => $dia,
                ],
                [
                    'hora_entrada' => $datosDia['hora_entrada'] ?? null,
                    'hora_salida' => $datosDia['hora_salida'] ?? null,
                    'descanso_minutos' => $datosDia['descanso_minutos'] ?? 0,
                    'activo' => $activo,
                ]
            );
        }

        return redirect()
            ->route('admin.usuarios.horarios', $usuario)
            ->with('success', 'Horarios actualizados correctamente.');
    }
}
