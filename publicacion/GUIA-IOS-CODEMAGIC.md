# Publicar la app en iPhone (App Store) sin tener Mac

La app ya está preparada para iPhone: nombre "Rabí Olam", identificador
`pe.edu.rabiolam.app`, permiso de cámara explicado, español, solo iPhone y
declaración de cifrado. Falta compilarla en una Mac: lo hace **Codemagic** en la
nube (plan gratis: 500 minutos al mes; cada compilación tarda unos 15).

## 1. Cuenta de desarrollador de Apple (una vez)
1. Entrar a <https://developer.apple.com/programs/enroll/>.
2. Inscribirse **como organización** (a nombre del colegio). Pide el número
   **D-U-N-S** del colegio; si no lo tiene, Apple lo tramita gratis (tarda 1–2 semanas).
3. Pagar 99 dólares al año.

## 2. Registrar la app en App Store Connect (una vez)
1. <https://appstoreconnect.apple.com> → Apps → **+** → Nueva app.
2. Plataforma iOS · Nombre: **Rabí Olam** · Idioma: Español (México o España) ·
   Bundle ID: **pe.edu.rabiolam.app** · SKU: `rabiolam-app`.

## 3. Llave para que Codemagic suba la app (una vez)
1. App Store Connect → Usuarios y acceso → **Integraciones** → App Store Connect API → **+**.
2. Nombre: `Codemagic` · Acceso: **App Manager**. Descargar el archivo `.p8`
   (solo se puede descargar una vez) y anotar el **Issuer ID** y el **Key ID**.

## 4. Codemagic (una vez)
1. <https://codemagic.io> → entrar con la cuenta donde está el repositorio del proyecto.
2. Agregar la aplicación (el repositorio). Codemagic lee el archivo `codemagic.yaml`
   que ya está en la raíz del proyecto.
3. Team settings → Integrations → **App Store Connect** → conectar con el `.p8`,
   el Issuer ID y el Key ID. Nombre de la integración: **Rabi Olam** (exacto).
4. App settings → Environment variables → grupo **rabi_olam**:
   - `API_URL` = `https://<dirección-del-servidor>/api/v1`
5. Code signing identities → iOS → dejar que Codemagic **genere** el certificado
   de distribución y el perfil para `pe.edu.rabiolam.app`.

## 5. Compilar y subir
- En Codemagic: **Start new build** → workflow **"iPhone → TestFlight / App Store"**.
- Al terminar, la app aparece en **TestFlight** (App Store Connect). Ahí se instala en
  iPhones de prueba con la app TestFlight, antes de publicarla.

## 6. Enviar a revisión de Apple
En App Store Connect, en la versión 1.0:
- **Capturas de iPhone** (6,9" o 6,5"): se sacan de un iPhone con TestFlight o del
  simulador.
- **Descripción**: la misma de Play Store (ver `GUIA-PLAY-STORE.md`).
- **Política de privacidad**: `https://<servidor>/privacidad`.
- **Privacidad de la app**: las mismas respuestas de la sección 6 de la guía de Play Store.
- **Información para la revisión**: una cuenta de apoderado de demostración con su
  contraseña (Apple la pide porque la app requiere iniciar sesión).
- **Clasificación por edad**: 4+.

## Notificaciones push en iPhone (coordinar con Darío)
Para que lleguen los avisos al iPhone, el proyecto de Firebase necesita una **llave
APNs** de Apple: developer.apple.com → Certificates, IDs & Profiles → Keys → **+** →
"Apple Push Notifications service (APNs)". Se descarga un `.p8` que se sube en
Firebase → Configuración del proyecto → Cloud Messaging → app de iOS.
