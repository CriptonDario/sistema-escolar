<#
  Genera el paquete firmado (.aab) de la app "Rabí Olam" para subir a Play Store.

  Uso (en PowerShell):
    .\publicacion\compilar-android.ps1 -Servidor https://app.rabiolam.edu.pe

  Requiere: la llave en E:\llaves\rabi-olam-app y app_movil\android\key.properties
  (ya creados), y Flutter en E:\herramientas\flutter.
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

$env:Path = "E:\herramientas\flutter\bin;" + $env:Path
$env:ANDROID_HOME = 'E:\Android\Sdk'
$env:JAVA_HOME = 'E:\Programas\Android Studio\jbr'
$env:PUB_CACHE = 'E:\herramientas\pub-cache'
$env:GRADLE_USER_HOME = 'E:\herramientas\gradle'

# Número de compilación según la fecha y hora (siempre crece): 26112215 = 22/11/2026 15h.
$numero = Get-Date -Format 'yyMMddHH'

Push-Location $app
try {
    flutter test
    if ($LASTEXITCODE -ne 0) { throw 'Las pruebas fallaron: no se compila.' }

    flutter build appbundle --release --build-number=$numero --dart-define=API_URL="$Servidor/api/v1"
    if ($LASTEXITCODE -ne 0) { throw 'La compilación falló.' }

    $aab = Join-Path $app 'build\app\outputs\bundle\release\app-release.aab'
    Write-Host ''
    Write-Host "Listo: $aab" -ForegroundColor Green
    Write-Host "Versión interna: $numero. Súbelo en Play Console → Pruebas → Prueba cerrada (o Producción)."
} finally {
    Pop-Location
}
