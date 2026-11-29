<?php

namespace App\Http\Controllers\Web;

use App\Enums\Rol;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Hoja para imprimir las claves iniciales que todavía no se usaron, en tiras
 * para recortar y entregar en mano a cada familia, alumno o trabajador.
 */
class ClavePendienteController extends Controller
{
    private const ROLES = [
        'apoderado' => 'Apoderados',
        'alumno' => 'Alumnos',
        'personal' => 'Personal',
    ];

    public function index(Request $request): View
    {
        $filtros = $request->validate(['rol' => ['nullable', Rule::in(array_keys(self::ROLES))]]);
        $rol = $filtros['rol'] ?? null;

        return view('claves.pendientes', [
            'cuentas' => User::query()
                ->where(['debe_cambiar_clave' => true, 'activo' => true])
                ->whereNotNull('clave_inicial')
                ->when($rol, fn ($q, $valor) => $q->where('rol', Rol::from($valor)))
                ->orderBy('rol')->orderBy('nombre')
                ->get(),
            'roles' => self::ROLES,
            'filtroRol' => $rol,
        ]);
    }
}
