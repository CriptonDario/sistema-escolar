# Sistema Escolar

Sistema para colegios de nivel inicial, primaria y secundaria, con secciones
configurables por grado, y su app móvil.

```
sistema-escolar/
├── backend/     API y lógica del sistema — Laravel 12, PHP 8.2+
└── app_movil/   App Flutter (Android e iOS)
```

Es una reescritura limpia del sistema anterior (`C:\laragon\www\sitio`), que
sigue funcionando sin cambios mientras este se completa.

---

## Estado

| Parte | Estado |
|---|---|
| Login del panel y de la app, roles, bloqueo por intentos fallidos | Hecho, con pruebas |
| Cambio obligatorio de la contraseña inicial | Hecho, con pruebas |
| Identidad del colegio (nombre, logo, color) configurable | Hecho, con pruebas |
| Grados por nivel y secciones A, B, C… configurables | Hecho, con pruebas |
| Alumnos, personal y apoderados (con sus hijos) | Hecho, con pruebas |
| Padre, madre o apoderado desde la ficha del alumno y desde el Excel: se reconoce por su celular (su usuario en la app); los hermanos comparten la misma cuenta | Hecho, con pruebas |
| Alumnos y personal desde Excel: plantilla para llenar (con desplegables de aula y tipo), subir el archivo (crea o actualiza por código; si una fila tiene un error no entra nada) y descargar la lista | Hecho, con pruebas |
| Kiosco de asistencia para alumnos y personal | Hecho, con pruebas |
| Historial de asistencia con descarga para Excel | Hecho, con pruebas |
| Mensajes al apoderado (ingreso, tardanza, salida, permiso, tarea, conducta, comunicado) | Hecho, con pruebas |
| Permisos de alumnos | Hecho, con pruebas |
| Matrículas por año | Hecho, con pruebas |
| Materias y notas, con bimestres, trimestres o semestres y escala numérica o literal por nivel | Hecho, con pruebas |
| Horarios por aula | Hecho, con pruebas |
| Tareas y agenda | Hecho, con pruebas |
| Conducta y tutoría | Hecho, con pruebas |
| Comunicados a todo el colegio, un nivel o un aula | Hecho, con pruebas |
| Usuarios del sistema y configuración | Hecho, con pruebas |
| API para la app: asistencia, mensajes, notas, horario, tareas, conducta, comunicados | Hecho, con pruebas |
| Notificaciones push (Firebase) | Hecho, probado contra un Firebase simulado |
| WhatsApp (UltraMsg o Meta), Sofía y facturación electrónica SUNAT vía Nubefact, configurables | Hecho, probado contra servicios simulados; falta probar con las cuentas reales |
| Pagos con recibo y estado de cuenta, conceptos, gastos e inventario | Hecho, con pruebas |
| Pensiones en línea: el apoderado marca los meses en la app o el portal y paga con Mercado Pago (tarjeta, Yape y otros). Se confirma al instante: por el aviso de Mercado Pago o preguntándole mientras el apoderado espera. Queda un recibo por mes y le llega un mensaje | Hecho, con pruebas; falta probarlo con una cuenta real de Mercado Pago |
| Visitantes y bitácora de incidencias | Hecho, con pruebas |
| Asignación de docentes y sus funciones en la API (aulas, notas, tareas, conducta, horario) | Hecho, con pruebas |
| Importar los datos del sistema anterior (`colegio:importar-anterior`) | Hecho, con pruebas; falta ejecutarlo contra la base real |
| Prueba sobre MySQL | Hecho: la suite completa pasa sobre MySQL 8.0 |
| Portal web de padres (`/familia`): mensajes y, por cada hijo, carné tamaño DNI con QR, asistencia, notas, tareas, horario, conducta, pagos y comunicados. Solo entra quien ya creó su contraseña en la app | Hecho, con pruebas |
| Matrícula en línea: el administrador la abre, el apoderado la pide desde la app o el portal y se confirma con el pago (en secretaría o en línea con Mercado Pago) | Hecho, con pruebas; falta probar el pago en línea con una cuenta real de Mercado Pago |
| Carné tamaño DNI con foto para alumnos, docentes y trabajadores; impresión individual y en lote | Hecho, con pruebas |
| Pases genéricos de visitante (VIS-01, VIS-02…): se entregan al ingresar y al escanearlos se marca la salida | Hecho, con pruebas |
| App móvil Flutter (guardia y admin, apoderado, alumno, docente) | Hecho, con pruebas; probada en el emulador de Android (22/11/2026). Falta un teléfono real. **Los avisos push aún no están en la app**: el servidor los envía, pero la app todavía no incluye Firebase |
| Clave inicial propia y al azar por cuenta, con hoja para imprimirlas | Hecho, con pruebas |

---

## Backend

### Instalar en una computadora de desarrollo

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed          # crea las tablas y los grados habituales
php artisan colegio:crear-admin admin                  # pide la contraseña
php artisan colegio:crear-admin porteria --rol=guardia
php artisan serve
```

Por defecto usa SQLite (`database/database.sqlite`), sin instalar nada más.

### Pruebas

```bash
php artisan test        # 273 pruebas
./vendor/bin/pint       # estilo de código
```

### Control de calidad

```bash
composer calidad
```

Ejecuta, en orden: el estilo del código (Pint), el análisis estático (PHPStan
nivel 5, sin excepciones ni líneas ignoradas), las pruebas y la consulta de
vulnerabilidades conocidas en las librerías. Todo debe salir en limpio antes de
publicar una versión.

### Poner en producción

1. Subir `backend/` al hosting y apuntar el dominio a `backend/public`.
2. En `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://…` y
   la base MySQL (`DB_CONNECTION=mysql`, `DB_HOST`, `DB_DATABASE`,
   `DB_USERNAME`, `DB_PASSWORD`), `SESSION_SECURE_COOKIE=true`,
   `SESSION_ENCRYPT=true`, `LOG_LEVEL=warning` y una `COLEGIO_CLAVE_INICIAL`
   propia (no `123456`). Si el hosting o Cloudflare ponen el https delante,
   `TRUSTED_PROXIES=*`.
3. `composer install --no-dev --optimize-autoloader`
4. `php artisan key:generate` (solo la primera vez)
5. `php artisan migrate --force --seed`
6. `php artisan colegio:crear-admin <usuario>`
7. `php artisan config:cache && php artisan route:cache`
   y `php artisan colegio:revisar-seguridad`: no debe quedar ningún "CORREGIR".
8. Programar la cola, que es la que envía las notificaciones push. En el cron
   del hosting, cada minuto:
   `php /ruta/backend/artisan queue:work --stop-when-empty --max-time=50`

Para el push hay que crear un proyecto en Firebase, descargar la clave de la
cuenta de servicio (JSON), guardarla fuera de `public/` y poner su ruta en
`FCM_CREDENCIALES`. Sin eso el sistema funciona igual: los mensajes quedan en
la bandeja de la app y solo falta el aviso instantáneo.

### Traer los datos del sistema anterior

1. En `.env`, completa `ANTERIOR_DB_HOST`, `ANTERIOR_DB_DATABASE`,
   `ANTERIOR_DB_USERNAME` y `ANTERIOR_DB_PASSWORD` con la base del sistema anterior.
2. `php artisan colegio:importar-anterior`

Trae grados y secciones, alumnos, personal, apoderados (una cuenta por cada
teléfono de apoderado), el historial de asistencia, las materias, los conceptos
de pago y las notas. Si `ANTERIOR_RUTA_FOTOS` apunta a la carpeta `uploads` del
sistema anterior, trae también las fotos del carné. Solo lee de la base
anterior y se puede repetir: lo que ya existe se salta. No trae contraseñas:
las cuentas nacen con la inicial. Con `--sin-asistencia` omite el historial.

### Integraciones opcionales

Se configuran en el panel, menú **Integraciones**. Las tres vienen apagadas y
el sistema funciona completo sin ellas.

| Integración | Qué hace | Qué se necesita |
|---|---|---|
| WhatsApp | Cada mensaje al apoderado sale también por WhatsApp | Cuenta de UltraMsg (instancia y token) o de Meta WhatsApp Business (Phone Number ID y token) |
| Mercado Pago | Los apoderados pagan la matrícula y las pensiones en línea (tarjeta, Yape y otros medios de Mercado Pago). El pago se confirma al instante y se registra con su recibo | El Access Token de la cuenta de Mercado Pago del colegio y un concepto de tipo pensión con su monto. El sistema debe estar publicado con https |
| Sofía | Recibe cada ingreso y salida y le escribe al apoderado | La dirección y el token que entrega Sofía |
| SUNAT | Emite la boleta o factura electrónica desde el recibo de un pago | Cuenta de Nubefact: ruta y token, y las series registradas ahí |

Los tokens se guardan cifrados con la `APP_KEY`: si esa clave cambia, hay que
volver a escribirlos. Los envíos salen por la cola, igual que el push, así que
necesitan el cron de `queue:work` (ver "Poner en producción"); en desarrollo,
`php artisan queue:work` en otra terminal.

### Pagos

| Cómo paga la familia | Cómo se entera el sistema |
|---|---|
| En secretaría (efectivo, transferencia, Yape o Plin al colegio) | Secretaría lo registra en **Pagos**: sale el recibo y al apoderado le llega un mensaje al instante |
| En línea, desde la app o el portal (Mercado Pago: tarjeta, Yape y otros) | Solo, al instante, por tres caminos: el aviso automático de Mercado Pago; la página a la que vuelve el apoderado; y, mientras espera en la app o abre sus pagos, el sistema le pregunta a Mercado Pago por ese cobro. Así se confirma aunque el aviso automático se demore |

Un Yape hecho directo al número del colegio no se puede detectar solo: Yape no
ofrece a los sistemas una forma de consultarlo. Por eso el pago automático pasa
por Mercado Pago, que acepta Yape en su página de pago.

En línea se cobra el primer concepto activo de tipo **pensión** (su monto es el
de cada mes). Un mes ya pagado nunca se cobra dos veces: si secretaría lo cobró
mientras el apoderado pagaba en línea, ese mes no se registra de nuevo y queda
anotado en el registro del sistema para devolverlo.

### Cómo está organizado

| Carpeta | Contenido |
|---|---|
| `app/Enums` | Valores fijos del dominio: roles, niveles, tipos de mensaje y de permiso |
| `app/Models` | Tablas y sus relaciones |
| `app/Services` | Reglas del negocio: registrar asistencia, enviar mensajes, push, crear cuentas |
| `app/Http/Controllers/Api/V1` | Entradas de la API; solo validan, llaman a un servicio y responden |
| `app/Http/Requests` | Validación de lo que llega |
| `app/Http/Resources` | Forma de lo que se responde |
| `app/Http/Middleware` | Control de rol y de cuenta habilitada |
| `tests/Feature` | Pruebas de cada flujo, de la petición a la base de datos |

### API

Base: `/api/v1`. Salvo el login, cada petición lleva
`Authorization: Bearer <token>`. `php artisan route:list --path=api` las lista todas.

| Quién | Rutas |
|---|---|
| Todos | `POST auth/login` · `POST auth/logout` · `POST auth/clave` · `GET perfil` · `POST dispositivos` |
| Admin y guardia | `POST asistencia/marcar` · `GET asistencia/hoy` · `GET asistencia/personas?q=` · `GET alumnos/{id}/apoderados?parentesco=padre\|madre\|apoderado` |
| Apoderado | `GET hijos` · `GET hijos/{id}/asistencia` · `GET mensajes` · `POST mensajes/{id}/leer` · `POST mensajes/leer-todos` |
| Alumno y personal | `GET mi/asistencia` |
| Admin | `admin/grados` · `admin/secciones` · `admin/alumnos` · `admin/personal` · `admin/apoderados?telefono=&alumno_id=` · `admin/permisos` · `POST admin/alumnos/{id}/apoderados` · `DELETE admin/alumnos/{id}/apoderados/{apoderado}` |

**Padre, madre o apoderado.** El vínculo alumno–apoderado guarda el parentesco
(`padre`, `madre` o `apoderado`) y cada apoderado se identifica por su celular,
que es su usuario en la app. Un mismo celular es una sola cuenta: los hermanos
la comparten. La ficha de un alumno (`admin/alumnos/{id}`) trae sus
`apoderados` con `parentesco`; `GET hijos` trae, para el apoderado que inició
sesión, a cada hijo con su `parentesco`. Un apoderado solo puede consultar a
los alumnos vinculados a su cuenta: con cualquier otro, la API responde 403.

### Reglas de asistencia

- El primer escaneo del día es la **entrada**. Es puntual hasta la hora
  configurada inclusive (con `07:30`, hasta las 07:30:59), más la tolerancia.
- El siguiente escaneo es la **salida**, salvo que haya pasado menos del mínimo
  configurado desde la entrada (60 minutos por defecto): así un doble escaneo
  en la puerta no le avisa al apoderado que su hijo "salió".
- Un tercer escaneo no cambia nada.
- Hora de entrada, tolerancia y mínimo para la salida se guardan en la tabla
  `ajustes` y mandan sobre los valores de `config/colegio.php`.

### Cuentas

Las cuentas de alumnos, personal y apoderados nacen con una **clave inicial
propia de cada cuenta**, al azar y fácil de leer (por ejemplo `K7M4-Q2PX`), y
deben cambiarla en su primer ingreso. El apoderado entra con su teléfono;
alumnos y personal, con su correo.

Secretaría entrega las claves impresas: panel → Apoderados → **Imprimir claves
por entregar** (`/claves-por-entregar`), en tiras para recortar. Cada tira
desaparece cuando su dueño crea su contraseña. Al restablecer una cuenta, el
panel muestra la clave nueva.

Si `COLEGIO_CLAVE_INICIAL` tiene un valor, todas nacen con ese mismo (modo
antiguo, solo para pruebas y demostraciones).

---

## App móvil

Una sola app para todos los perfiles; al iniciar sesión muestra las pantallas del rol.

| Perfil | Pantallas |
|---|---|
| Administrador | **Inicio**: asistencia del día, alumnos activos, sin apoderado y sin aula. **Alumnos**: por nivel, grado y sección, búsqueda, y la ficha de cada alumno con sus padres o apoderados (llamar, agregar, desvincular) y dar un permiso. Además, todo lo de la puerta |
| Guardia | Escanear el carné (cámara o código a mano), buscar por nombre para marcar a mano y resumen del día. Al marcar o buscar a un alumno ve quién puede recogerlo (madre, padre o apoderado) y le llama con un toque |
| Apoderado | Mensajes (ingreso, salida, permisos, tareas, comunicados, pagos) y, por cada hijo: carné tamaño DNI con QR, asistencia, notas, tareas, horario, conducta, pagos y comunicados |
| Alumno | Carné con su QR, notas, tareas, asistencia, horario, conducta y comunicados |
| Docente | Sus aulas (registrar notas, publicar tareas, registrar conducta), su horario, su asistencia y su carné |

### Dispositivos

- **Android 7.0 o superior** (casi todos los teléfonos en uso), de 32 y 64 bits.
- **iPhone y iPad con iOS 15 o superior.** Compilarla para iOS requiere una Mac con Xcode
  (`flutter build ipa`); el permiso de cámara y las llamadas ya están configurados.
- **Teléfonos pequeños, letra grande y tablets:** en pantallas anchas el menú pasa al
  costado y el contenido no se estira; en las pequeñas todo se desplaza. Las pruebas
  abren la app en una pantalla de 4" con la letra al 130 % y en una tablet de 10".

### Requisitos

- Flutter en `C:\srclutter` (agrega `C:\srclutterin` al PATH).
- Android Studio con el SDK de Android.
- Para compilar con complementos en Windows hay que activar el **Modo de desarrollador**
  (`start ms-settings:developers`).

### Probarla

```bash
# 1. En una terminal: el servidor, con datos de demostración
cd backend
php artisan db:seed --class=DemoSeeder      # solo en desarrollo
php artisan serve --host=0.0.0.0

# 2. En otra terminal: la app
cd app_movil
flutter run                                  # emulador de Android
flutter run --dart-define=API_URL=http://192.168.1.50:8000/api/v1   # teléfono real: la IP de tu PC
```

Cuentas de demostración: `porteria` / `Guardia2026` (guardia),
`987654321` / `123456` (apoderado), `luis.ramos@demo.edu.pe` / `123456` (docente),
`ana.perez@demo.edu.pe` / `123456` (alumna). Las tres últimas piden crear una contraseña propia.

### Pruebas

```bash
flutter analyze
flutter test                                 # 46 pruebas con un servidor simulado
flutter test test/contrato_test.dart --dart-define=API_REAL=http://127.0.0.1:8000/api/v1 \
  --dart-define=ADMIN_USUARIO=admin --dart-define=ADMIN_CLAVE=...   # opcional: incluye al administrador
```

La última es la prueba de contrato: usa un servidor Laravel de verdad (con los
datos de demostración) y comprueba que las respuestas traen lo que las
pantallas leen. Cambia contraseñas y crea registros, así que debe apuntar a
una base de desarrollo.

### Publicarla

```bash
flutter build apk --release --split-per-abi --dart-define=API_URL=https://tu-colegio.edu.pe/api/v1
```

La versión publicada solo acepta `https`. El ícono ya es el escudo del colegio
(`assets/icono.png`; tras cambiarlo, `dart run flutter_launcher_icons`).

Para Play Store la app debe ir firmada con una llave propia del colegio. Se
crea una sola vez y hay que guardarla bien: sin ella no se pueden publicar
actualizaciones.

```bash
keytool -genkey -v -keystore colegio.jks -keyalg RSA -keysize 2048 -validity 10000 -alias colegio
```

Luego crea `app_movil/android/key.properties` (no se sube al repositorio):

```properties
storeFile=C:/ruta/segura/colegio.jks
storePassword=la-contraseña-del-almacén
keyAlias=colegio
keyPassword=la-contraseña-de-la-llave
```

Con ese archivo presente, `flutter build appbundle --release --dart-define=API_URL=…`
genera el paquete firmado que se sube a Play Store. Sin él, se firma con la
llave de desarrollo, que sirve para probar pero no para publicar.

## Seguridad

Lo que el sistema hace por su cuenta:

- **Contraseñas** cifradas (bcrypt); nadie puede leerlas, ni el administrador.
- **Permisos por rol** en cada pantalla y en cada dirección de la API. Un
  apoderado solo ve a sus hijos; las fotos solo las ve quien corresponde.
- **Freno de intentos**: 5 fallos bloquean esa cuenta 15 minutos, y 40 fallos
  desde una misma dirección la bloquean 10 minutos (frena a quien prueba la
  contraseña inicial contra muchas cuentas).
- **Tope de peticiones** en la API, por teléfono.
- **Cabeceras de seguridad** en todas las respuestas (no se puede incrustar en
  otro sitio, no carga programas ajenos, https obligatorio cuando lo hay).
- **Cierre de sesiones** al cambiar o restablecer una contraseña y al
  desactivar una cuenta: en la app y en la web.
- **Registro de seguridad** (panel → Sistema → Seguridad): ingresos, intentos
  fallidos, bloqueos, cambios de contraseña, cuentas e integraciones. No guarda
  contraseñas.
- **Secretos cifrados** en la base (tokens de WhatsApp, SUNAT, Mercado Pago).

Antes de publicar, y de vez en cuando después:

```bash
php artisan colegio:revisar-seguridad
```

Marca con "CORREGIR" lo que dejaría expuesto al colegio (modo de pruebas
encendido, sin https, cookies sin proteger).

Cada cuenta nace con su propia clave inicial al azar, así que saber el usuario
de alguien (por ejemplo, el teléfono de un apoderado que circula en el grupo
del aula) ya no basta para entrar a su cuenta. La clave inicial se guarda
cifrada y se borra en cuanto la persona crea la suya. La pantalla de Seguridad
muestra cuántas cuentas siguen sin activar.

## Lo que solo puede hacer el colegio

El sistema está completo, pero estas cuatro cosas dependen de cuentas del colegio:

1. **Publicar el backend con https** (hosting con PHP 8.2+ y MySQL). Pasos en
   "Poner en producción". Sin esto la app solo funciona conectada por cable a la
   computadora de desarrollo.
2. **Pagos en línea**: en el panel, Integraciones → Pagos en línea, pegar el
   Access Token de la cuenta de Mercado Pago del colegio y activarlo. Necesita
   el punto 1 para que los pagos se confirmen solos.
3. **Notificaciones push**: crear un proyecto en Firebase, descargar la clave de
   la cuenta de servicio y poner su ruta en `FCM_CREDENCIALES` (ver "Poner en
   producción"). Sin esto los mensajes llegan igual, pero el apoderado los ve al
   abrir la app.
4. **Play Store**: crear la llave de firma (arriba) y la cuenta de desarrollador
   de Google Play.

Las pruebas pasan sobre SQLite y sobre MySQL 8.0. Para repetirlas sobre MySQL,
con una base vacía solo para pruebas:
`DB_CONNECTION=mysql DB_DATABASE=sistema_escolar_test DB_USERNAME=root php vendor/bin/phpunit`.
