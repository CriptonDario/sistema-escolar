@extends('layouts.base')

@section('titulo', 'Claves por entregar')

@push('estilos')
<style>
    body { background: #f3f4f8; }
    .hoja { max-width: 900px; margin: 24px auto; }
    .tiras { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
    .tira { background: #fff; border: 1px dashed #9aa0ab; border-radius: 8px; padding: 12px 14px; break-inside: avoid; }
    .tira .colegio { font-size: .75rem; font-weight: 700; color: var(--col-primario); text-transform: uppercase; letter-spacing: .04em; }
    .tira .nombre { font-weight: 700; margin: 2px 0 6px; }
    .tira .dato { font-size: .85rem; color: #4b5260; }
    .tira .clave { font-family: Consolas, monospace; font-size: 1.35rem; font-weight: 700; letter-spacing: .08em; }
    .tira .nota { font-size: .72rem; color: #6b7280; margin-top: 6px; }
    @media print {
        body { background: #fff; }
        .no-imprimir { display: none !important; }
        .hoja { margin: 0; max-width: none; }
    }
</style>
@endpush

@section('cuerpo')
<div class="hoja">
    <div class="no-imprimir d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h4 mb-1">Claves por entregar</h1>
            <p class="text-muted mb-0">
                Cuentas que todavía no crearon su contraseña. Recorta cada tira y entrégala en mano a su dueño.
                Una tira desaparece de esta lista cuando la persona entra y crea su propia contraseña.
            </p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ url()->previous() }}" class="btn btn-outline-secondary">Volver</a>
            <button type="button" class="btn btn-primary" onclick="window.print()"><i class="bi bi-printer"></i> Imprimir</button>
        </div>
    </div>

    <form method="GET" class="no-imprimir d-flex gap-2 mb-3">
        <select name="rol" class="form-select w-auto" onchange="this.form.submit()">
            <option value="">Todas las cuentas</option>
            @foreach ($roles as $valor => $etiqueta)
                <option value="{{ $valor }}" @selected($filtroRol === $valor)>{{ $etiqueta }}</option>
            @endforeach
        </select>
    </form>

    @if ($cuentas->isEmpty())
        <div class="alert alert-success">No hay claves por entregar: todas las cuentas ya crearon su contraseña.</div>
    @else
        <div class="tiras">
            @foreach ($cuentas as $cuenta)
                <div class="tira">
                    <div class="colegio">{{ $marca->nombre }} · App del colegio</div>
                    <div class="nombre">{{ $cuenta->nombre }}</div>
                    <div class="dato">Usuario: <strong>{{ $cuenta->usuario }}</strong></div>
                    <div class="dato">Clave inicial: <span class="clave">{{ $cuenta->clave_inicial }}</span></div>
                    <div class="nota">Al entrar por primera vez, la app te pedirá crear tu propia contraseña. No compartas esta clave.</div>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
