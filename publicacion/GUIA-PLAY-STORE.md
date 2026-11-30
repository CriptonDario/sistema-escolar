# Publicar la app en Play Store — guía y respuestas listas

App: **Rabí Olam** · Identificador: `pe.edu.rabiolam.app` (no se puede cambiar después de publicar)

Material en esta carpeta:

| Archivo | Para qué campo de Play Console |
|---|---|
| `play-store/icono-512.png` | Ícono de la app (512 × 512) |
| `play-store/grafico-1024x500.png` | Gráfico de funciones (1024 × 500) |
| `play-store/capturas/*.png` | Capturas de teléfono (7, de 1080 × 2160) |
| `play-store/fuente/grafico.html` | Fuente del gráfico, por si hay que cambiar el texto |

Política de privacidad: **`https://<dirección-del-servidor>/privacidad`**
(ya está hecha en el sistema; antes de publicar, llenar en el `.env`
`COLEGIO_CONTACTO_CORREO`, `COLEGIO_CONTACTO_TELEFONO` y `COLEGIO_DIRECCION`).

---

## 1. Ficha de la tienda

**Nombre** (máx. 30): `Rabí Olam`

**Descripción breve** (máx. 80):
> Asistencia, avisos, notas y carné QR del colegio Rabí Olam, en tu celular.

**Descripción completa** (máx. 4000):

> La app oficial de la I.E.P. Rabí Olam para padres, madres, apoderados, alumnos y docentes.
>
> PARA LAS FAMILIAS
> • Aviso cuando tu hijo entra y sale del colegio, y si llega tarde.
> • Notas por trimestre, tareas, horario, conducta y comunicados.
> • Carné digital de cada hijo con su código QR.
> • Estado de cuenta y pago de pensiones en línea (tarjeta, Yape y otros medios de Mercado Pago), confirmado al momento.
> • Matrícula en línea.
>
> PARA LOS ALUMNOS
> • Tu carné con código QR para marcar en la puerta.
> • Tus notas, tareas, horario y asistencia.
>
> PARA LOS DOCENTES
> • Registra notas, publica tareas y anota la conducta de tus aulas.
> • Tu horario, tu asistencia y tu carné.
>
> PARA LA PORTERÍA
> • Marca la entrada y salida escaneando el carné, con la foto del alumno en pantalla para comprobar que es él.
> • Resumen del día: presentes, tardanzas y salidas.
>
> Las cuentas las entrega el colegio. Si aún no tienes la tuya, pídela en secretaría.

**Categoría:** Educación · **Etiquetas:** escuela, colegio, asistencia
**Correo de contacto (público):** el de secretaría · **Sitio web:** la dirección del servidor

---

## 2. Acceso a la app (para los revisores de Google)

La app pide iniciar sesión, así que Google exige una cuenta de prueba.
Crear en el servidor real **una cuenta de apoderado de demostración** con un hijo de
prueba, ya activada (con su contraseña creada), y poner en Play Console:

- Usuario: `<teléfono de la cuenta demo>`
- Contraseña: `<la que se le haya puesto>`
- Instrucción: "Inicie sesión con estos datos. Verá los avisos y la información del alumno de prueba."

---

## 3. Anuncios
**¿La app contiene anuncios?** No.

---

## 4. Clasificación de contenido (cuestionario IARC)

- Categoría: **Referencia, noticias o educación**.
- Violencia, sexo, lenguaje, drogas, apuestas: **No** a todo.
- ¿Los usuarios pueden interactuar o intercambiar contenido entre sí? **No**
  (el colegio envía avisos; las familias no pueden escribirse entre ellas).
- ¿Comparte la ubicación del usuario? **No**.
- ¿Permite compras digitales? **No** (la matrícula se paga en la web de Mercado Pago; es un servicio, no contenido digital).

Resultado esperado: **Apto para todo público**.

---

## 5. Público objetivo — ⚠️ DECISIÓN DEL COLEGIO

Google pregunta las edades de quienes usan la app.

- Si **solo** los alumnos de **secundaria** (13+) tendrán cuenta: marcar **13-15, 16-17 y 18+**.
- Si también los de **primaria** tendrán cuenta: hay que marcar **menores de 13**, y la app
  entra en la "Política de familias" de Google: revisión más estricta. La app ya cumple lo
  principal (sin anuncios, sin compartir ubicación, sin chat), pero la revisión tarda más.

Recomendación: empezar con cuentas de alumno solo para secundaria (los de primaria usan la app
a través de su apoderado), y marcar 13+.

---

## 6. Seguridad de los datos (formulario "Data safety")

**¿La app recopila o comparte datos de usuario?** Sí, recopila. **No comparte**
(los proveedores que trabajan para el colegio —servidor, Firebase, Mercado Pago, Nubefact— no cuentan como "compartir").

**¿Los datos se cifran en tránsito?** Sí (https).
**¿Los usuarios pueden pedir que se eliminen sus datos?** Sí →
URL: `https://<dirección-del-servidor>/privacidad#eliminar-cuenta`

| Tipo de dato (Google) | ¿Recopilado? | Obligatorio | Para qué |
|---|---|---|---|
| Información personal → **Nombre** | Sí | Sí | Funcionalidad de la app, gestión de cuenta |
| Información personal → **Dirección de correo** | Sí (docentes y alumnos) | Sí | Gestión de cuenta |
| Información personal → **Número de teléfono** | Sí (apoderados) | Sí | Gestión de cuenta, comunicaciones |
| Información personal → **ID de usuario** | Sí | Sí | Funcionalidad de la app |
| Información financiera → **Historial de compras** | Sí (pagos al colegio) | Sí | Funcionalidad de la app |
| Fotos y videos | **No** (la cámara solo lee el QR; no se guarda) | — | — |
| Ubicación, contactos, mensajes, salud, audio, archivos | **No** | — | — |
| ID del dispositivo u otros IDs | **Sí, cuando Darío active las notificaciones** (token de Firebase) | No | Notificaciones |

Ninguno se usa para publicidad ni analítica.

---

## 7. Otros formularios de Play Console

- **Aplicación gubernamental:** No.
- **Funciones financieras:** No (no presta, no invierte; solo muestra pagos al colegio).
- **Salud:** No.
- **Permisos:** la app solo usa **cámara** (leer el QR en portería) e **internet**.

---

## 8. Cuenta de desarrollador y prueba cerrada

- Cuenta de Google Play: 25 dólares, una sola vez.
- **Cuenta personal nueva:** Google exige una **prueba cerrada con 12 personas durante 14 días**
  antes de poder publicar. Docentes y algunos apoderados sirven como probadores.
- **Cuenta de organización** (a nombre del colegio, con número D-U-N-S): no tiene ese requisito.

---

## 9. Compilar y subir el paquete

Antes:

1. **Dirección del servidor** con https, ya funcionando (el script comprueba que responda en `/up`).
2. **Llave de firma** y `app_movil/android/key.properties` apuntando a ella. Es **una sola llave
   para siempre**: la primera versión que se sube fija cuál vale, y las actualizaciones firmadas
   con otra llave se rechazan. Guardar una copia de respaldo fuera de la computadora.
   La llave y su contraseña **nunca** van a GitHub.

Compilar (en PowerShell, desde la carpeta del proyecto):

```powershell
.\publicacion\compilar-android.ps1 -Servidor https://<servidor>
```

Corre las pruebas, pone el número de versión interna según la fecha y hora (siempre crece) y deja
el paquete en `app_movil\build\app\outputs\bundle\release\app-release.aab`.

Subir: Play Console → Prueba y lanzamiento → **Prueba cerrada** (cuenta personal) o
**Producción** → Crear versión → subir el `.aab`.

- Aceptar **"Firma de apps de Google Play"** (viene activada).
- Si pide el archivo de desofuscación, subir
  `app_movil\build\app\outputs\mapping\release\mapping.txt`.
- Notas de la versión: "Primera versión de la app del colegio."

La revisión de Google tarda de unas horas a unos días.

**Actualizaciones:** subir la versión visible en `app_movil/pubspec.yaml` si se quiere
(`1.0.0` → `1.0.1`) y volver a ejecutar el script; el número interno ya sube solo.

**Qué se puede cambiar:** identificador y nombre en `app_movil/android/publicacion.properties`
(el identificador **no** se puede cambiar después de la primera publicación).

---

# App Store (iPhone) — lo equivalente

- Ya listo en la app: nombre, identificador, permiso de cámara, idioma español, declaración de
  cifrado, solo iPhone.
- **Etiqueta de privacidad de App Store Connect:** mismas respuestas que la tabla de la sección 6
  ("Datos vinculados al usuario": nombre, correo, teléfono, ID de usuario, historial de compras;
  "No se usan para rastreo").
- **Cuenta de prueba para Apple:** la misma de la sección 2.
- **Clasificación por edad:** 4+.
- **Capturas de iPhone:** Apple las pide en tamaño de iPhone (6,9" o 6,5"); se sacan cuando la app
  se compile en Codemagic o en una Mac.
- Falta: cuenta de Apple Developer (99 dólares al año) y compilar en Codemagic o en una Mac.
