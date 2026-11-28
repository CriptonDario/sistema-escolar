import 'package:flutter/foundation.dart';

/// El servidor del colegio en producción. La versión que se publica en Play
/// Store (compilada con --release) se conecta aquí.
const String servidorDelColegio = 'https://rabiolam.edu.pe/api/v1';

/// Dónde está el servidor del colegio.
///
/// Se puede fijar al compilar:
///   flutter run --dart-define=API_URL=http://192.168.1.50:8000/api/v1
///
/// Sin eso, la versión publicada usa [servidorDelColegio] y la de desarrollo
/// apunta a la computadora vista desde el emulador de Android (10.0.2.2 es
/// "el localhost de la PC").
const String apiUrlPorDefecto = String.fromEnvironment(
  'API_URL',
  defaultValue: kReleaseMode ? servidorDelColegio : 'http://10.0.2.2:8000/api/v1',
);
