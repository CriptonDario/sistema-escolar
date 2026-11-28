{{-- La tabla de alumnos. La búsqueda en vivo pide solo esto y lo reemplaza. --}}
@php($verAula = ! is_numeric($filtros['seccion_id'] ?? null))
<div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom small text-muted">
    <span>
        @if ($alumnos->total())
            Mostrando {{ $alumnos->firstItem() }}–{{ $alumnos->lastItem() }} de <strong class="text-body">{{ number_format($alumnos->total()) }}</strong>
        @else
            Sin resultados
        @endif
    </span>
    <span class="cargando-indicador spinner-border spinner-border-sm text-primary" role="status"><span class="visually-hidden">Cargando…</span></span>
</div>
<div class="table-responsive">
    <table class="table table-hover align-middle mb-0 tabla-alumnos">
        <thead class="table-light">
            <tr>
                <th class="ps-3 text-muted" style="width: 3rem">#</th>
                <th>Alumno</th>
                @if ($verAula)<th>Aula</th>@endif
                <th>Apoderado</th>
                <th class="d-none d-xl-table-cell">Cuenta</th>
                <th class="text-end pe-3">Acciones</th>
            </tr>
        </thead>
        <tbody>
        @forelse ($alumnos as $alumno)
            @php($editar = route('alumnos.edit', $alumno))
            <tr class="{{ $alumno->activo ? '' : 'inactivo' }}">
                <td class="ps-3 text-muted small">{{ $alumnos->firstItem() + $loop->index }}</td>
                <td>
                    <a href="{{ $editar }}" class="fw-bold text-body text-decoration-none">{{ $alumno->apellidos }}, {{ $alumno->nombres }}</a>
                    <div class="small text-muted">{{ $alumno->codigo }}@if ($alumno->dni) · DNI {{ $alumno->dni }}@endif</div>
                </td>
                @if ($verAula)<td class="small">{{ $alumno->aula() ?? 'Sin aula' }}</td>@endif
                <td>
                    @forelse ($alumno->apoderados as $apoderado)
                        <div class="small"><span class="fw-semibold">{{ $apoderado->nombres }}</span>
                            <span class="text-muted">· {{ $apoderado->telefono }}</span></div>
                    @empty
                        <small class="text-danger"><i class="bi bi-exclamation-circle"></i> Sin apoderado</small>
                    @endforelse
                </td>
                <td class="d-none d-xl-table-cell">
                    <small class="{{ $alumno->user ? '' : 'text-muted' }}">{{ $alumno->user?->usuario ?? 'Sin cuenta' }}</small>
                </td>
                <td class="text-end pe-3" style="white-space: nowrap">
                    @unless ($alumno->activo)<span class="badge bg-secondary me-1">De baja</span>@endunless
                    <a href="{{ route('alumnos.carne', $alumno) }}" class="btn btn-sm btn-outline-primary" title="Ver carné"><i class="bi bi-person-vcard"></i></a>
                    <a href="{{ $editar }}" class="btn btn-sm btn-outline-warning" title="Editar"><i class="bi bi-pencil-fill"></i></a>
                    @if ($alumno->activo)
                        <form action="{{ route('alumnos.destroy', $alumno) }}" method="POST" class="d-inline"
                              onsubmit="return confirm('¿Dar de baja a este alumno? Su historial se conserva.')">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Dar de baja"><i class="bi bi-person-dash-fill"></i></button>
                        </form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-center text-muted p-5">
                <i class="bi bi-search fs-3 d-block mb-2"></i>
                No hay alumnos que coincidan.
                @if (! empty($filtros['q']) || $filtros['sin_apoderado'] || $filtros['estado'] !== 'activos')
                    <a href="{{ route('alumnos.index', array_filter(['nivel' => $filtros['nivel'] ?? null, 'seccion_id' => $filtros['seccion_id'] ?? null])) }}">Quitar filtros</a>
                @endif
            </td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@if ($alumnos->hasPages())
    <div class="card-footer bg-white">{{ $alumnos->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
@endif
