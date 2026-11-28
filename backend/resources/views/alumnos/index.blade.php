@extends('layouts.panel')

@section('titulo', 'Alumnos')
@section('icono', 'bi-mortarboard')

@section('acciones')
    @include('partials.excel', ['ruta' => 'alumnos', 'que' => 'alumnos', 'filtros' => $filtros])
    <a href="{{ route('carnes.lote', array_filter(['seccion_id' => is_numeric($filtros['seccion_id'] ?? null) ? $filtros['seccion_id'] : null])) }}"
       class="btn btn-outline-primary" target="_blank" rel="noopener">
        <i class="bi bi-printer"></i> {{ is_numeric($filtros['seccion_id'] ?? null) ? 'Carnés de esta aula' : 'Imprimir carnés' }}
    </a>
    <a href="{{ route('alumnos.create') }}" class="btn btn-primary fw-bold"><i class="bi bi-plus-lg"></i> Nuevo alumno</a>
@endsection

@section('contenido')
{{-- ── Contadores: también sirven de filtro ── --}}
<div class="row g-3 mb-3 contadores">
    <div class="col-6 col-md-3">
        <a href="{{ route('alumnos.index') }}" class="card border-0 shadow-sm h-100 text-decoration-none contador">
            <div class="card-body py-3">
                <div class="small text-muted"><i class="bi bi-people-fill"></i> Alumnos activos</div>
                <div class="fs-3 fw-bold text-body">{{ number_format($resumen->total) }}</div>
            </div>
        </a>
    </div>
    <div class="col-6 col-md-3">
        <a href="{{ route('alumnos.index', ['sin_apoderado' => 1]) }}" class="card border-0 shadow-sm h-100 text-decoration-none contador @if ($filtros['sin_apoderado']) activo @endif">
            <div class="card-body py-3">
                <div class="small text-muted"><i class="bi bi-person-exclamation"></i> Sin apoderado</div>
                <div class="fs-3 fw-bold {{ $resumen->sinApoderado ? 'text-danger' : 'text-success' }}">{{ number_format($resumen->sinApoderado) }}</div>
            </div>
        </a>
    </div>
    <div class="col-6 col-md-3">
        <a href="{{ route('alumnos.index', ['seccion_id' => 'ninguna']) }}" class="card border-0 shadow-sm h-100 text-decoration-none contador @if (($filtros['seccion_id'] ?? null) === 'ninguna') activo @endif">
            <div class="card-body py-3">
                <div class="small text-muted"><i class="bi bi-door-open"></i> Sin aula</div>
                <div class="fs-3 fw-bold {{ $resumen->sinAula ? 'text-warning' : 'text-body' }}">{{ number_format($resumen->sinAula) }}</div>
            </div>
        </a>
    </div>
    <div class="col-6 col-md-3">
        <a href="{{ route('alumnos.index', ['estado' => 'baja']) }}" class="card border-0 shadow-sm h-100 text-decoration-none contador @if ($filtros['estado'] === 'baja') activo @endif">
            <div class="card-body py-3">
                <div class="small text-muted"><i class="bi bi-person-dash"></i> De baja</div>
                <div class="fs-3 fw-bold text-secondary">{{ number_format($resumen->deBaja) }}</div>
            </div>
        </a>
    </div>
</div>

<div class="row g-3">
    {{-- ── Niveles, grados y secciones ── --}}
    <div class="col-lg-4 col-xl-3">
        <nav class="card border-0 shadow-sm navegacion-aulas" aria-label="Aulas">
            <div class="card-header bg-white fw-bold"><i class="bi bi-diagram-3"></i> Grados y secciones</div>
            <div class="list-group list-group-flush">
                <a href="{{ route('alumnos.index', array_filter(['estado' => $filtros['estado'] !== 'activos' ? $filtros['estado'] : null])) }}"
                   class="list-group-item list-group-item-action d-flex justify-content-between align-items-center @if (empty($filtros['nivel']) && empty($filtros['seccion_id'])) active @endif">
                    Todos <span class="badge rounded-pill text-bg-light border">{{ $resumen->total }}</span>
                </a>
            </div>
            @php($abierto = $resumen->nivelAbierto($filtros))
            @foreach ($resumen->niveles as $clave => $nivel)
                <details class="nivel" @if ($abierto === $clave || ($abierto === null && count($resumen->niveles) === 1)) open @endif>
                    <summary class="d-flex justify-content-between align-items-center">
                        <span class="fw-bold">{{ $nivel['nivel']->etiqueta() }}</span>
                        <span>
                            @if ($nivel['sinApoderado'])<span class="punto-alerta" title="{{ $nivel['sinApoderado'] }} sin apoderado"></span>@endif
                            <span class="badge rounded-pill text-bg-light border">{{ $nivel['total'] }}</span>
                        </span>
                    </summary>
                    <div class="px-3 pb-3">
                        <a href="{{ route('alumnos.index', ['nivel' => $clave]) }}"
                           class="small d-inline-block mb-2 @if (($filtros['nivel'] ?? null) === $clave) fw-bold @endif">Ver todo {{ $nivel['nivel']->etiqueta() }}</a>
                        @foreach ($nivel['grados'] as $grado)
                            <div class="grado mb-2">
                                <div class="small text-muted d-flex justify-content-between">
                                    <span>{{ $grado['grado']->nombre }}</span><span>{{ $grado['total'] }}</span>
                                </div>
                                <div class="d-flex flex-wrap gap-1 mt-1">
                                    @foreach ($grado['secciones'] as $seccion)
                                        <a href="{{ route('alumnos.index', ['seccion_id' => $seccion['seccion']->id]) }}"
                                           class="btn btn-sm seccion @if ((string) ($filtros['seccion_id'] ?? '') === (string) $seccion['seccion']->id) btn-primary @else btn-outline-secondary @endif"
                                           title="{{ $seccion['seccion']->nombreCompleto() }}: {{ $seccion['total'] }} alumnos{{ $seccion['sinApoderado'] ? ', '.$seccion['sinApoderado'].' sin apoderado' : '' }}">
                                            <span class="fw-bold">{{ $seccion['seccion']->nombre }}</span>
                                            <span class="cantidad">{{ $seccion['total'] }}</span>
                                            @if ($seccion['sinApoderado'])<span class="punto-alerta"></span>@endif
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </details>
            @endforeach
            <div class="card-footer bg-white small text-muted"><span class="punto-alerta"></span> hay alumnos sin apoderado</div>
        </nav>
    </div>

    {{-- ── Lista ── --}}
    <div class="col-lg-8 col-xl-9">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <h2 class="h5 fw-bold mb-3">{{ $resumen->titulo($filtros) }}</h2>
                <form method="GET" action="{{ route('alumnos.index') }}" class="row g-2 align-items-center" data-busqueda-viva="resultados" role="search">
                    @foreach (['nivel', 'seccion_id'] as $campo)
                        @if (! empty($filtros[$campo]))<input type="hidden" name="{{ $campo }}" value="{{ $filtros[$campo] }}">@endif
                    @endforeach
                    <div class="col-md-6">
                        <div class="input-group">
                            <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                            <input type="search" name="q" class="form-control" placeholder="Buscar por apellidos, nombres o código"
                                   value="{{ $filtros['q'] ?? '' }}" aria-label="Buscar alumnos" autocomplete="off" autofocus>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <select name="estado" class="form-select" aria-label="Estado">
                            <option value="activos" @selected($filtros['estado'] === 'activos')>Activos</option>
                            <option value="baja" @selected($filtros['estado'] === 'baja')>De baja</option>
                            <option value="todos" @selected($filtros['estado'] === 'todos')>Todos</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" role="switch" id="sin_apoderado" name="sin_apoderado" value="1" @checked($filtros['sin_apoderado'])>
                            <label class="form-check-label small" for="sin_apoderado">Solo sin apoderado</label>
                        </div>
                    </div>
                    <noscript><div class="col-12"><button type="submit" class="btn btn-outline-primary btn-sm">Buscar</button></div></noscript>
                </form>
            </div>
            <div id="resultados" aria-live="polite">
                @include('alumnos.partials.resultados')
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/busqueda-viva.js') }}?v={{ filemtime(public_path('js/busqueda-viva.js')) }}"></script>
@endpush
