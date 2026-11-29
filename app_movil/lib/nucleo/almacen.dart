import 'dart:convert';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Lo que la app recuerda entre un uso y otro: la sesión y el servidor.
abstract class Almacen {
  Future<Map<String, dynamic>?> leer(String clave);
  Future<void> guardar(String clave, Map<String, dynamic> valor);
  Future<void> borrar(String clave);
}

/// Guarda cifrado en el almacén seguro del teléfono (Keystore en Android,
/// Llavero en iPhone): el token de la sesión no queda legible en las copias de
/// seguridad ni en un teléfono rooteado.
///
/// Las versiones anteriores de la app lo guardaban en las preferencias sin
/// cifrar; si encuentra un dato ahí, lo pasa al almacén seguro y lo borra.
class AlmacenDelTelefono implements Almacen {
  AlmacenDelTelefono({FlutterSecureStorage? seguro}) : _seguro = seguro ?? const FlutterSecureStorage();

  final FlutterSecureStorage _seguro;

  @override
  Future<Map<String, dynamic>?> leer(String clave) async {
    var texto = await _seguro.read(key: clave);

    if (texto == null) {
      final antiguas = await SharedPreferences.getInstance();
      texto = antiguas.getString(clave);
      if (texto != null) {
        await _seguro.write(key: clave, value: texto);
        await antiguas.remove(clave);
      }
    }

    if (texto == null) return null;
    try {
      return jsonDecode(texto) as Map<String, dynamic>;
    } on FormatException {
      return null;
    }
  }

  @override
  Future<void> guardar(String clave, Map<String, dynamic> valor) async {
    await _seguro.write(key: clave, value: jsonEncode(valor));
  }

  @override
  Future<void> borrar(String clave) async {
    await _seguro.delete(key: clave);
    await (await SharedPreferences.getInstance()).remove(clave);
  }
}

/// Guarda solo en memoria: para las pruebas.
class AlmacenEnMemoria implements Almacen {
  final Map<String, Map<String, dynamic>> _datos = {};

  @override
  Future<Map<String, dynamic>?> leer(String clave) async => _datos[clave];

  @override
  Future<void> guardar(String clave, Map<String, dynamic> valor) async => _datos[clave] = valor;

  @override
  Future<void> borrar(String clave) async => _datos.remove(clave);
}
