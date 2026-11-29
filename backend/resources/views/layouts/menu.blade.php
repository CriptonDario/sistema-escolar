{{-- Menú del panel. Se imprime dos veces: en la barra lateral de escritorio y
     en el panel deslizable del móvil.

     Las secciones son plegables: abierta queda la de la pantalla en la que
     estás, así el menú completo cabe sin tener que desplazarlo. --}}
@php
    $puerta = auth()->user()->tieneRol(\App\Enums\Rol::Admin, \App\Enums\Rol::Guardia);
    $secciones = \App\Support\MenuDelPanel::para(auth()->user());
@endphp
<ul>
    <li><a href="{{ route('panel') }}" class="{{ request()->routeIs('panel') ? 'active' : '' }}"><i class="bi bi-house-door"></i> Inicio</a></li>
    @if ($puerta)
        <li><a href="{{ route('kiosco') }}" class="destacado"><i class="bi bi-qr-code-scan"></i> Abrir Kiosco</a></li>
    @endif
</ul>

@foreach ($secciones as $titulo => $enlaces)
    @php($abierta = collect($enlaces)->contains(fn ($enlace) => request()->routeIs($enlace[1])))
    <details class="grupo-menu" @if ($abierta) open @endif>
        <summary>{{ $titulo }} <span class="cuenta">{{ count($enlaces) }}</span><i class="bi bi-chevron-down flecha"></i></summary>
        <ul>
            @foreach ($enlaces as [$ruta, $patron, $icono, $texto])
                <li><a href="{{ route($ruta) }}" class="{{ request()->routeIs($patron) ? 'active' : '' }}"><i class="bi {{ $icono }}"></i> {{ $texto }}</a></li>
            @endforeach
        </ul>
    </details>
@endforeach

<ul class="mt-2 border-top border-secondary pt-2">
    <li><a href="#" data-bs-toggle="modal" data-bs-target="#modal-mi-clave" class="text-info"><i class="bi bi-key"></i> Cambiar mi clave</a></li>
    <li>
        <form action="{{ route('logout') }}" method="POST">
            @csrf
            <a href="#" class="text-danger" onclick="this.closest('form').submit(); return false;"><i class="bi bi-box-arrow-right"></i> Cerrar sesión</a>
        </form>
    </li>
</ul>
