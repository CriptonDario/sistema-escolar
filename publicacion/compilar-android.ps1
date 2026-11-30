<#
  Genera el paquete firmado (.aab) de la app "Rabí Olam" para subir a Play Store.

  Uso (en PowerShell):
    .\publicacion\compilar-android.ps1 -Servidor https://app.rabiolam.edu.pe

  Requiere: app_movil\android\key.properties apuntando a la llave de firma (una sola
  para siempre; nunca va a GitHub) y Flutter instalado. Busca Flutter, el SDK de
  Android y Java en las carpetas de siempre de cada computadora; si no están ahí,
  usa los que ya estén configurados.
#>
param(
    [Parameter(Mandatory = $true)]
    [string] $Servidor
)

$ErrorActionPreference = 'Stop'

$Servidor = $Servidor.TrimEnd('/')
if (-not $Servidor.StartsWith('https://')) {
    throw 'El servidor debe empezar con https:// (la versión publicada no acepta conexiones sin cifrar).'
}

$app = Join-Path $PSScriptRoot '..\app_movil' | Resolve-Path
if (-not (Test-Path (Join-Path $app 'android\key.properties'))) {
    throw 'Falta android\key.properties: sin la llave de firma no se puede publicar.'
}

# Comprueba que el servidor responde antes de compilar contra él.
try {
    $null = Invoke-WebRequest "$Servidor/up" -UseBasicParsing -TimeoutSec 15
} catch {
    throw "El servidor $Servidor no responde en /up. Publícalo primero (ver README, 'Poner en producción')."
}

# Herramientas: la primera carpeta que exista en esta computadora.
function Get-PrimeraCarpeta([string[]] $carpetas) {
    $carpetas | Where-Object { $_ -and (Test-Path $_) } | Select-Object -First 1
}
$flutter = Get-PrimeraCarpeta @('E:\herramientas\flutter\bin', 'C:\src\flutter\bin')
if ($flutter) { $env:Path = "$flutter;" + $env:Path }
$sdk = Get-PrimeraCarpeta @('E:\Android\Sdk', "$env:LOCALAPPDATA\Android\Sdk")
if ($sdk) { $env:ANDROID_HOME = $sdk }
$java = Get-PrimeraCarpeta @('E:\Programas\Android Studio\jbr', 'C:\Program Files\Android\Android Studio\jbr')
if ($java) { $env:JAVA_HOME = $java }
if (Test-Path 'E:\herramientas') {
    $env:PUB_CACHE = 'E:\herramientas\pub-cache'
    $env:GRADLE_USER_HOME = 'E:\herramientas\gradle'
}
if (-not (Get-Command flutter -ErrorAction SilentlyContinue)) {
    throw 'No se encontró Flutter. Instálalo o agrega su carpeta bin al PATH.'
}

# Número de compilación según la fecha y hora (siempre crece): 26112215 = 22/11/2026 15h.
$numero = Get-Date -Format 'yyMMddHH'

Push-Location $app
try {
    flutter test
    if ($LASTEXITCODE -ne 0) { throw 'Las pruebas fallaron: no se compila.' }

    # Código ofuscado; los símbolos quedan en build\simbolos para leer errores de la app publicada.
    flutter build appbundle --release --build-number=$numero --dart-define=API_URL="$Servidor/api/v1" --obfuscate --split-debug-info=build/simbolos
    if ($LASTEXITCODE -ne 0) { throw 'La compilación falló.' }

    $aab = Join-Path $app 'build\app\outputs\bundle\release\app-release.aab'
    Write-Host ''
    Write-Host "Listo: $aab" -ForegroundColor Green
    Write-Host "Versión interna: $numero. Súbelo en Play Console → Pruebas → Prueba cerrada (o Producción)."
} finally {
    Pop-Location
}
