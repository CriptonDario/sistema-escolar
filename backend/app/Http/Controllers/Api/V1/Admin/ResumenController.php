<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ResumenDeAulasResource;
use App\Support\ResumenDeAulas;

/** Alumnos por nivel, grado y sección: el inicio de la app del administrador. */
class ResumenController extends Controller
{
    public function __invoke(): ResumenDeAulasResource
    {
        return new ResumenDeAulasResource(ResumenDeAulas::calcular());
    }
}
