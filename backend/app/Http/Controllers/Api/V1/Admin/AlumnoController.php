<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\GuardarAlumno;
use App\Http\Controllers\Controller;
use App\Http\Requests\FiltrarAlumnosRequest;
use App\Http\Requests\GuardarAlumnoRequest;
use App\Http\Resources\AlumnoResource;
use App\Models\Alumno;
use App\Services\Cuentas\CreadorDeCuentas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AlumnoController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filtros = $request->validate((new FiltrarAlumnosRequest)->rules() + ['activo' => ['nullable', 'boolean']]);

        // Sin "estado" ni "activo", la API lista a todos (como siempre lo hizo).
        $filtros['estado'] ??= isset($filtros['activo']) ? ($request->boolean('activo') ? 'activos' : 'baja') : 'todos';
        $filtros['sin_apoderado'] = $request->boolean('sin_apoderado');

        $alumnos = Alumno::query()
            ->filtrar($filtros)
            ->with(['seccion.grado', 'user', 'apoderados'])
            ->ordenLista($filtros)
            ->paginate(30);

        return AlumnoResource::collection($alumnos);
    }

    public function store(GuardarAlumnoRequest $request, GuardarAlumno $guardar): JsonResponse
    {
        $alumno = $guardar->ejecutar($request->validated());

        return (new AlumnoResource($alumno->load(['seccion.grado', 'user', 'apoderados'])))->response()->setStatusCode(201);
    }

    public function show(Alumno $alumno): AlumnoResource
    {
        return new AlumnoResource($alumno->load(['seccion.grado', 'user', 'apoderados']));
    }

    public function update(GuardarAlumnoRequest $request, Alumno $alumno, GuardarAlumno $guardar): AlumnoResource
    {
        return new AlumnoResource($guardar->ejecutar($request->validated(), $alumno)->load(['seccion.grado', 'user', 'apoderados']));
    }

    /** No se borra: su historial de asistencia debe conservarse. Se da de baja. */
    public function destroy(Alumno $alumno, CreadorDeCuentas $cuentas): JsonResponse
    {
        $cuentas->darDeBaja($alumno);

        return response()->json(['message' => 'Alumno dado de baja.']);
    }
}
