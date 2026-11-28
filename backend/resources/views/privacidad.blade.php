@extends('layouts.base')

@section('titulo', 'Política de privacidad')

@section('cuerpo')
{{-- Página pública: la enlazan Play Store y App Store. No muestra datos de nadie. --}}
<main class="container py-5" style="max-width: 760px">
    <div class="text-center mb-4">
        @if ($marca->logo)
            <img src="{{ asset($marca->logo) }}" alt="" style="height: 72px" class="mb-3">
        @endif
        <h1 class="h3 fw-bold">Política de privacidad</h1>
        <p class="text-muted mb-0">{{ $marca->nombre }} · Sistema escolar y app del colegio</p>
        <p class="text-muted small">Última actualización: 22 de noviembre de 2026</p>
    </div>

    <div class="card">
        <div class="card-body p-4">
            <p>
                {{ $marca->nombre }} (en adelante, "el colegio") usa este sistema y su app para llevar la
                asistencia, las notas, los comunicados, los pagos y la seguridad de la puerta. Aquí explicamos
                qué datos se usan, para qué y cómo puedes ejercer tus derechos, conforme a la Ley N.° 29733,
                Ley de Protección de Datos Personales del Perú, y su reglamento.
            </p>

            <h2 class="h5 fw-bold mt-4">Quién puede usar la app</h2>
            <p>
                Solo las personas a quienes el colegio les dio una cuenta: alumnos, padres, madres y apoderados,
                docentes, personal de puerta y administración. En la app no se pueden crear cuentas: las crea el
                colegio. Cada persona ve únicamente lo que le corresponde; por ejemplo, un apoderado solo ve a los
                alumnos que el colegio registró como sus hijos o a su cargo.
            </p>

            <h2 class="h5 fw-bold mt-4">Qué datos se usan</h2>
            <ul>
                <li><strong>Del alumno:</strong> nombres y apellidos, DNI, fecha de nacimiento, foto del carné,
                    grado y sección, horas de entrada y salida, notas, conducta, tareas y estado de pagos.</li>
                <li><strong>De los padres, madres y apoderados:</strong> nombres, número de celular, parentesco con
                    el alumno y quién está autorizado para recogerlo.</li>
                <li><strong>Del personal:</strong> nombres, DNI, cargo, correo y asistencia.</li>
                <li><strong>De la cuenta:</strong> usuario y contraseña (guardada cifrada; nadie puede leerla).</li>
                <li><strong>De los pagos:</strong> conceptos, montos, fechas y recibos. Los datos de la tarjeta
                    los recibe solo Mercado Pago; el colegio nunca los ve ni los guarda.</li>
            </ul>

            <h2 class="h5 fw-bold mt-4">Permisos del celular</h2>
            <ul>
                <li><strong>Cámara:</strong> solo para leer el código QR de los carnés en la puerta del colegio.
                    La app no toma fotos ni graba video, y no guarda nada de la cámara.</li>
                <li><strong>Internet:</strong> para comunicarse con el servidor del colegio.</li>
                <li><strong>Teléfono:</strong> la app puede abrir la marcación para llamar a un apoderado, pero la
                    llamada la hace la persona; la app no hace llamadas sola.</li>
            </ul>
            <p>
                La app <strong>no</strong> usa tu ubicación, tus contactos, tus fotos ni tus archivos;
                <strong>no</strong> muestra publicidad y <strong>no</strong> usa servicios de análisis ni de
                rastreo. En el celular solo guarda la sesión abierta, para no pedir la contraseña cada vez.
            </p>

            <h2 class="h5 fw-bold mt-4">Para qué se usan</h2>
            <p>
                Únicamente para la gestión escolar: registrar y avisar la asistencia, comunicar notas, tareas y
                comunicados, controlar quién entra y quién recoge a cada alumno, emitir recibos y comprobantes,
                y confirmar los pagos. No se venden ni se usan con fines comerciales.
            </p>

            <h2 class="h5 fw-bold mt-4">Con quién se comparten</h2>
            <p>Solo con los servicios que el colegio necesita para funcionar, y solo los datos indispensables:</p>
            <ul>
                <li><strong>Mercado Pago:</strong> para procesar los pagos en línea.</li>
                <li><strong>El servicio de mensajería de WhatsApp</strong> que use el colegio: para avisar a los
                    apoderados (por ejemplo, la hora de entrada o un pago recibido).</li>
                <li><strong>El proveedor de facturación electrónica</strong> autorizado por SUNAT: para emitir
                    boletas y facturas.</li>
                <li><strong>El servicio de alojamiento</strong> donde funciona el servidor del colegio.</li>
                <li>Las autoridades, cuando la ley lo exija.</li>
            </ul>

            <h2 class="h5 fw-bold mt-4">Cómo se protegen</h2>
            <p>
                Toda la información viaja cifrada (https). Las contraseñas se guardan cifradas, el acceso se
                limita según el rol de cada persona y las sesiones vencen solas. Las fotos de los alumnos no son
                públicas: solo las ve quien tiene permiso.
            </p>

            <h2 class="h5 fw-bold mt-4">Cuánto tiempo se guardan</h2>
            <p>
                Mientras el alumno o el trabajador tenga relación con el colegio, y después el tiempo que exijan
                las normas educativas, tributarias y contables. Cuando una persona deja el colegio, su cuenta
                se desactiva.
            </p>

            <h2 class="h5 fw-bold mt-4">Tus derechos y cómo borrar tu cuenta</h2>
            <p>
                Puedes pedir ver, corregir o eliminar tus datos, u oponerte a su uso (derechos ARCO). También
                puedes pedir que se elimine tu cuenta de la app y sus datos. Hazlo en la
                <strong>secretaría del colegio</strong>, en persona o por los canales oficiales del colegio. Te
                responderemos dentro de los plazos que fija la ley. Los datos que la ley obliga a conservar
                (por ejemplo, los comprobantes de pago) se guardan solo por ese tiempo.
            </p>

            <h2 class="h5 fw-bold mt-4">Menores de edad</h2>
            <p>
                Los datos de los alumnos los entrega su padre, madre o apoderado al matricularlos, y se usan solo
                para su educación y seguridad. Las cuentas de los alumnos solo muestran su propia información.
            </p>

            <h2 class="h5 fw-bold mt-4">Cambios</h2>
            <p class="mb-0">
                Si esta política cambia, publicaremos aquí la versión nueva con su fecha.
            </p>
        </div>
    </div>
</main>
@endsection
