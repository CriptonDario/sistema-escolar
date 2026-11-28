{{--
    Botón "Excel" de una lista: descargar la plantilla, exportar lo que se ve
    e importar un archivo. Recibe:
      $ruta     prefijo de las rutas ('alumnos', 'personal')
      $que      cómo se llaman los registros ('alumnos', 'docentes y trabajadores')
      $filtros  los filtros de la pantalla, para exportar lo mismo que se ve
--}}
<div class="btn-group">
    <button type="button" class="btn btn-outline-success dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
        <i class="bi bi-file-earmark-excel"></i> Excel
    </button>
    <ul class="dropdown-menu dropdown-menu-end">
        <li>
            <a class="dropdown-item" href="{{ route($ruta.'.plantilla') }}">
                <i class="bi bi-file-earmark-arrow-down"></i> Descargar plantilla para llenar
            </a>
        </li>
        <li>
            <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#importar-excel">
                <i class="bi bi-upload"></i> Subir desde Excel
            </button>
        </li>
        <li><hr class="dropdown-divider"></li>
        <li>
            <a class="dropdown-item" href="{{ route($ruta.'.exportar', array_filter($filtros ?? [])) }}" data-con-filtros>
                <i class="bi bi-download"></i> Descargar lista en Excel
            </a>
        </li>
    </ul>
</div>

@push('scripts')
<div class="modal fade" id="importar-excel" tabindex="-1" aria-labelledby="importar-excel-titulo" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route($ruta.'.importar') }}" enctype="multipart/form-data" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title" id="importar-excel-titulo"><i class="bi bi-file-earmark-excel text-success"></i> Subir {{ $que }} desde Excel</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <ol class="small ps-3">
                    <li><a href="{{ route($ruta.'.plantilla') }}">Descarga la plantilla</a> y llénala, una persona por fila.</li>
                    <li>Si el código ya existe, se actualizan sus datos; si no, se registra.</li>
                    <li>Si alguna fila tiene un error, no se guarda nada y te decimos qué corregir.</li>
                </ol>
                <label for="archivo-excel" class="form-label fw-bold">Archivo (.xlsx, .xls o .csv, hasta 5 MB)</label>
                <input type="file" name="archivo" id="archivo-excel" class="form-control" required
                       accept=".xlsx,.xls,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel,text/csv">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-success fw-bold"><i class="bi bi-upload"></i> Importar</button>
            </div>
        </form>
    </div>
</div>
@endpush
