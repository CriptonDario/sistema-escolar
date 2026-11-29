@extends('layouts.base')

@section('titulo', 'Política de privacidad')

@php
    $contacto = config('colegio.contacto');
    $correo = $contacto['correo'] ?? null;
    $telefono = $contacto['telefono'] ?? null;
    $direccion = $contacto['direccion'] ?? null;
    $actualizada = '22 de noviembre de 2026';
    $medios = array_filter([
        $correo ? 'en <a href="mailto:'.e($correo).'">'.e($correo).'</a>' : null,
        $telefono ? 'al teléfono '.e($telefono) : null,
    ]);
    $comoContactar = $medios ? implode(' o ', $medios) : 'en la secretaría del colegio';
@endphp

@push('estilos')
<style>
    body { background: #f3f4f8; }
    .legal { max-width: 820px; margin: 32px auto; background: #fff; border-radius: 14px; padding: 36px 40px; box-shadow: 0 1px 3px rgba(0,0,0,.06); }
    .legal h1 { font-size: 1.7rem; font-weight: 800; }
    .legal h2 { font-size: 1.15rem; font-weight: 700; margin-top: 28px; color: var(--col-primario); }
    .legal p, .legal li { line-height: 1.6; color: #2b2f36; }
    .legal .cabecera { display: flex; align-items: center; gap: 14px; margin-bottom: 18px; }
    .legal .cabecera img { width: 56px; height: 56px; object-fit: contain; }
    @media (max-width: 600px) { .legal { margin: 0; border-radius: 0; padding: 24px 20px; } }
</style>
@endpush

@section('cuerpo')
<main class="legal">
    <div class="cabecera">
        @if ($marca->logo)
            <img src="{{ asset($marca->logo) }}" alt="">
        @endif
        <div>
            <h1 class="mb-0">Política de privacidad</h1>
            <div class="text-muted">{{ $marca->nombre }} · App y portal del colegio</div>
        </div>
    </div>

    <p class="text-muted">Última actualización: {{ $actualizada }}</p>

    <p>
        Esta política explica qué datos personales usa la app y el sistema de <strong>{{ $marca->nombre }}</strong>
        (en adelante, "el colegio"), para qué los usa y qué derechos tienes sobre ellos, conforme a la
        Ley N.° 29733, Ley de Protección de Datos Personales del Perú, y su reglamento.
    </p>

    <h2>1. Quién es responsable de tus datos</h2>
    <p>
        El responsable es el colegio <strong>{{ $marca->nombre }}</strong>.
        @if ($direccion) Dirección: {{ $direccion }}. @endif
        Puedes contactarnos {!! $comoContactar !!}.
    </p>

    <h2>2. Quién usa la app</h2>
    <p>
        La app es para la comunidad del colegio: padres, madres y apoderados; alumnos; docentes y personal; y el
        personal de portería. No hay registro abierto: <strong>las cuentas las crea el colegio</strong> y se entregan
        en persona, con una clave inicial que cada persona cambia al entrar por primera vez.
    </p>

    <h2>3. Qué datos usamos</h2>
    <ul>
        <li><strong>De los alumnos:</strong> nombres y apellidos, código de carné, grado y sección, foto del carné,
            asistencia (horas de entrada y salida), notas, tareas, conducta, horario, permisos, matrícula y pagos.</li>
        <li><strong>De los apoderados:</strong> nombres, número de teléfono (que es también su usuario), parentesco
            y los hijos a su cargo.</li>
        <li><strong>Del personal:</strong> nombres, correo, cargo, foto del carné y asistencia.</li>
        <li><strong>Del teléfono:</strong> un identificador para enviarte notificaciones (si las activas). No
            recogemos tu ubicación, contactos, fotos de tu galería ni otros datos del teléfono.</li>
        <li><strong>Cámara:</strong> solo la usa el personal de portería para leer el código QR de los carnés.
            No se guardan fotos ni videos de la cámara.</li>
    </ul>

    <h2>4. Para qué los usamos</h2>
    <ul>
        <li>Registrar la entrada y salida de alumnos y personal, y avisar al apoderado.</li>
        <li>Comunicar al apoderado tardanzas, permisos, tareas, conducta y comunicados del colegio.</li>
        <li>Mostrar a cada familia las notas, horario, asistencia y pagos de sus hijos.</li>
        <li>Gestionar matrículas y pagos, y emitir los comprobantes que exige la ley.</li>
        <li>Mantener la seguridad del sistema (por ejemplo, registrar intentos de ingreso fallidos).</li>
    </ul>
    <p>No usamos tus datos para publicidad ni los vendemos a nadie.</p>

    <h2>5. Con quién se comparten</h2>
    <p>Solo con proveedores que el colegio necesita para que el servicio funcione, y únicamente para eso:</p>
    <ul>
        <li><strong>Alojamiento del sistema:</strong> el servidor donde se guardan los datos.</li>
        <li><strong>Google Firebase:</strong> para enviar las notificaciones al teléfono.</li>
        <li><strong>WhatsApp</strong> (a través de Meta o UltraMsg), si el colegio lo activa: para enviar los mismos avisos por WhatsApp.</li>
        <li><strong>Mercado Pago:</strong> si pagas la matrícula en línea. Los datos de tu tarjeta los maneja
            Mercado Pago; el colegio no los ve ni los guarda.</li>
        <li><strong>Nubefact:</strong> para emitir boletas y facturas electrónicas ante la SUNAT.</li>
    </ul>
    <p>También podremos entregar datos cuando una autoridad competente lo exija conforme a ley.</p>

    <h2>6. Cómo los protegemos</h2>
    <ul>
        <li>Toda la comunicación viaja cifrada (https).</li>
        <li>Las contraseñas se guardan cifradas: nadie puede leerlas, ni siquiera el colegio.</li>
        <li>Cada persona ve solo lo que le corresponde: un apoderado solo ve a sus hijos.</li>
        <li>Las fotos no son públicas: solo las ve quien tiene permiso.</li>
        <li>En el teléfono, la sesión se guarda en el almacenamiento seguro del sistema.</li>
    </ul>

    <h2>7. Datos de menores de edad</h2>
    <p>
        Los datos de los alumnos los registra el colegio como parte del servicio educativo, con conocimiento de sus
        padres o apoderados. Los alumnos usan la app para consultar su propia información (carné, notas, tareas y
        horario) y no pueden comunicarse con otras personas a través de ella.
    </p>

    <h2>8. Cuánto tiempo los guardamos</h2>
    <p>
        Mientras el alumno o la persona forme parte del colegio, y después durante los plazos que exigen las normas
        educativas y tributarias. Al dar de baja a una persona, su cuenta se desactiva y deja de poder ingresar.
    </p>

    <h2 id="eliminar-cuenta">9. Tus derechos y cómo eliminar tu cuenta</h2>
    <p>
        Puedes pedir en cualquier momento <strong>acceder</strong> a tus datos, <strong>corregirlos</strong>,
        <strong>eliminarlos</strong> u <strong>oponerte</strong> a su uso (derechos ARCO).
    </p>
    <p>
        Para <strong>eliminar tu cuenta</strong> y tus datos, escríbenos
        @if ($correo) a <a href="mailto:{{ $correo }}?subject=Eliminar%20mi%20cuenta">{{ $correo }}</a> @else a la secretaría del colegio @endif
        indicando tu nombre y tu usuario (tu teléfono o correo). Responderemos en un plazo máximo de 10 días hábiles.
        Se conservarán solo los datos que la ley obliga a guardar (por ejemplo, comprobantes de pago), y la cuenta
        dejará de funcionar.
    </p>
    <p>
        Si no estás conforme con la respuesta, puedes acudir a la Autoridad Nacional de Protección de Datos Personales
        del Ministerio de Justicia y Derechos Humanos.
    </p>

    <h2>10. Cambios a esta política</h2>
    <p>
        Si cambiamos esta política, publicaremos la nueva versión en esta misma página con su fecha de actualización.
    </p>
</main>
@endsection
