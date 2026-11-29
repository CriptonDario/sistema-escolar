import 'package:audioplayers/audioplayers.dart';
import 'package:flutter/services.dart';

/// Qué pasó al marcar en la puerta. Cada uno suena y vibra distinto, para que
/// el portero sepa el resultado sin mirar la pantalla.
enum ResultadoMarca {
  /// Entrada puntual o salida: subida alegre, una vibración corta.
  bien('ok.wav'),

  /// Llegó tarde: dos pitidos medios, vibración media.
  tarde('tarde.wav'),

  /// Ya estaba marcado: un pitido suave, sin vibrar.
  repetido('info.wav'),

  /// Sin internet: quedó guardada para enviarse después. Pitido suave y vibración corta.
  guardada('info.wav'),

  /// Código que no existe o error: tono grave, vibración fuerte.
  error('error.wav');

  const ResultadoMarca(this.sonido);

  final String sonido;

  static ResultadoMarca desdeEvento(String? evento) => switch (evento) {
    'entrada' || 'salida' => bien,
    'tardanza' => tarde,
    'entrada_ya_registrada' || 'salida_ya_registrada' => repetido,
    _ => repetido,
  };
}

/// Sonido y vibración de la portería. Si el teléfono no puede reproducir
/// (o en las pruebas), se calla sin romper nada.
class AvisosDePuerta {
  AvisosDePuerta({this.activo = true});

  /// Falso en las pruebas.
  final bool activo;

  AudioPlayer? _reproductor;

  Future<void> avisar(ResultadoMarca resultado) async {
    if (!activo) return;

    try {
      switch (resultado) {
        case ResultadoMarca.bien || ResultadoMarca.guardada:
          await HapticFeedback.lightImpact();
        case ResultadoMarca.tarde:
          await HapticFeedback.mediumImpact();
        case ResultadoMarca.error:
          await HapticFeedback.heavyImpact();
        case ResultadoMarca.repetido:
          break;
      }
    } on Object {
      // Sin vibrador: no pasa nada.
    }

    try {
      // Se mezcla con lo que suene en el teléfono (la radio del portero) sin pausarlo.
      final reproductor = _reproductor ??= AudioPlayer()
        ..setReleaseMode(ReleaseMode.stop)
        ..setAudioContext(AudioContextConfig(focus: AudioContextConfigFocus.mixWithOthers).build());
      await reproductor.stop();
      await reproductor.play(AssetSource('sonidos/${resultado.sonido}'));
    } on Object {
      // Sin audio: el color y el texto en pantalla siguen avisando.
    }
  }

  Future<void> cerrar() async => _reproductor?.dispose();
}
