import 'dart:async';

import 'package:flutter/foundation.dart';

import 'almacen.dart';
import 'api.dart';

/// Una marca escaneada sin internet, esperando para enviarse.
class MarcaPendiente {
  const MarcaPendiente({required this.codigo, required this.escaneada});

  final String codigo;
  final DateTime escaneada;

  Map<String, dynamic> aJson() => {'codigo': codigo, 'escaneada': escaneada.millisecondsSinceEpoch};

  static MarcaPendiente? desdeJson(Object? dato) {
    if (dato is! Map || dato['codigo'] is! String || dato['escaneada'] is! int) return null;
    return MarcaPendiente(codigo: dato['codigo'] as String, escaneada: DateTime.fromMillisecondsSinceEpoch(dato['escaneada'] as int));
  }
}

/// Una marca que el servidor no aceptó al enviarla (código que no existe,
/// marca de un día anterior...). Se muestra para que el portero la revise.
class MarcaRechazada {
  const MarcaRechazada({required this.codigo, required this.motivo});

  final String codigo;
  final String motivo;
}

/// Las marcas de la portería que no se pudieron enviar por falta de internet.
///
/// Se guardan en el teléfono (sobreviven si se cierra la app) y se envían
/// solas, en el orden en que se escanearon, cuando vuelve la conexión. Cada
/// una viaja con cuántos segundos hace que se escaneó, para que cuente con la
/// hora real del escaneo y no con la del envío.
class ColaDeMarcas extends ChangeNotifier {
  ColaDeMarcas({required this.api, required this.almacen, DateTime Function()? reloj, this.intervalo = const Duration(seconds: 20)})
    : _reloj = reloj ?? DateTime.now;

  static const _clave = 'marcas_pendientes';

  final Api api;
  final Almacen almacen;
  final Duration intervalo;
  final DateTime Function() _reloj;

  final List<MarcaPendiente> _pendientes = [];
  final List<MarcaRechazada> _rechazadas = [];
  bool _cargada = false;
  bool _enviando = false;
  bool _activa = false;
  Timer? _reintento;

  List<MarcaPendiente> get pendientes => List.unmodifiable(_pendientes);
  List<MarcaRechazada> get rechazadas => List.unmodifiable(_rechazadas);
  bool get enviando => _enviando;

  /// Empieza a enviar sola lo pendiente. Se llama al entrar a portería.
  Future<void> activar() async {
    await _cargar();
    _activa = true;
    unawaited(enviar());
  }

  /// Deja de reintentar (al cerrar sesión). Lo pendiente queda guardado.
  void detener() {
    _activa = false;
    _reintento?.cancel();
    _reintento = null;
  }

  Future<void> agregar(String codigo) async {
    await _cargar();
    _pendientes.add(MarcaPendiente(codigo: codigo, escaneada: _reloj()));
    await _guardar();
    notifyListeners();
    _programarReintento();
  }

  /// Un solo reintento a la vez, y solo si hay algo pendiente: sin marcas
  /// guardadas la cola no despierta al teléfono.
  void _programarReintento() {
    if (!_activa || _pendientes.isEmpty || _reintento != null) return;
    _reintento = Timer(intervalo, () {
      _reintento = null;
      enviar();
    });
  }

  void olvidarRechazadas() {
    _rechazadas.clear();
    notifyListeners();
  }

  /// Envía lo pendiente, de la más antigua a la más nueva. Si sigue sin
  /// internet, para y deja el resto para el próximo intento.
  Future<void> enviar() async {
    await _cargar();
    if (_enviando || _pendientes.isEmpty || api.token == null) return;

    _enviando = true;
    notifyListeners();
    try {
      while (_pendientes.isNotEmpty) {
        final marca = _pendientes.first;
        final segundos = _reloj().difference(marca.escaneada).inSeconds.clamp(0, 1 << 31);
        try {
          await api.post('asistencia/marcar', {'codigo': marca.codigo, 'hace_segundos': segundos});
        } on ErrorApi catch (error) {
          // Sin red (o el servidor caído): se reintenta después.
          if (error.estado == 0 || error.estado >= 500 || error.estado == 429) break;
          // Sin sesión: se espera a que alguien de portería vuelva a entrar.
          if (error.estado == 401 || error.estado == 403) break;
          _rechazadas.add(MarcaRechazada(codigo: marca.codigo, motivo: error.mensaje));
        }
        _pendientes.removeAt(0);
        await _guardar();
      }
    } finally {
      _enviando = false;
      notifyListeners();
      _programarReintento();
    }
  }

  Future<void> _cargar() async {
    if (_cargada) return;
    _cargada = true;
    final guardado = await almacen.leer(_clave);
    final lista = guardado?['marcas'];
    if (lista is List) {
      _pendientes.addAll(lista.map(MarcaPendiente.desdeJson).whereType<MarcaPendiente>());
    }
  }

  Future<void> _guardar() => almacen.guardar(_clave, {
    'marcas': [for (final m in _pendientes) m.aJson()],
  });

  @override
  void dispose() {
    detener();
    super.dispose();
  }
}
