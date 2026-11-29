<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\VincularApoderado;
use App\Enums\Parentesco;
use App\Http\Controllers\Controller;
use App\Http\Requests\VincularApoderadoRequest;
use App\Http\Resources\ApoderadoResource;
use App\Models\Alumno;
use App\Models\Apoderado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * El padre, la madre o el apoderado de un alumno, con su parentesco.
 *
 *   GET    alumnos/{alumno}/apoderados[?parentesco=madre]   admin y guardia
 *   POST   admin/alumnos/{alumno}/apoderados                 admin
 *   DELETE admin/alumnos/{alumno}/apoderados/{apoderado}     admin
 */
class ApoderadosDelAlumnoController extends Controller
{
    /** Quiénes son sus padres o apoderados (por ejemplo, para la puerta: quién puede recogerlo). */
    public function index(Request $request, Alumno $alumno): AnonymousResourceCollection
    {
        $filtros = $request->validate(['parentesco' => ['nullable', Rule::enum(Parentesco::class)]]);

        $relacion = $alumno->apoderados()->with('user')->orderBy('nombres');

        if (isset($filtros['parentesco'])) {
            $relacion->wherePivot('parentesco', $filtros['parentesco']);
        }

        $apoderados = $relacion->get();

        return ApoderadoResource::collection($apoderados)->additional(['alumno' => [
            'id' => $alumno->id,
            'codigo' => $alumno->codigo,
            'nombre' => $alumno->nombreCompleto(),
        ]]);
    }

    /** Vincula por celular: si ya es apoderado (de un hermano) se reutiliza su cuenta; si no, se crea. */
    public function store(VincularApoderadoRequest $request, Alumno $alumno, VincularApoderado $vincular): JsonResponse
    {
        $datos = $request->validated();
        $existia = Apoderado::conCelular($datos['telefono']) !== null;

        $apoderado = $vincular->ejecutar($alumno, (string) ($datos['nombres'] ?? ''), $datos['telefono'], Parentesco::from($datos['parentesco']));

        return (new ApoderadoResource($this->delAlumno($alumno, $apoderado)))
            ->additional(['cuenta_nueva' => ! $existia])
            ->response()->setStatusCode($existia ? 200 : 201);
    }

    public function destroy(Alumno $alumno, Apoderado $apoderado): JsonResponse
    {
        abort_unless($apoderado->esResponsableDe($alumno->id), 404, 'Ese apoderado no está vinculado a este alumno.');

        $alumno->apoderados()->detach($apoderado->id);

        return response()->json(['message' => 'Desvinculado. La cuenta del apoderado se conserva.']);
    }

    /** El apoderado cargado desde el alumno, para que traiga su parentesco con él. */
    private function delAlumno(Alumno $alumno, Apoderado $apoderado): Apoderado
    {
        return $alumno->apoderados()->with('user')->whereKey($apoderado->id)->firstOrFail();
    }
}
