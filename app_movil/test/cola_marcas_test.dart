import 'dart:convert';

import 'package:app_colegio/nucleo/almacen.dart';
import 'package:app_colegio/nucleo/api.dart';
import 'package:app_colegio/nucleo/cola_marcas.dart';
import 'package:app_colegio/pantallas/puerta/escaner.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';

/// Un servidor de mentira que se puede "desconectar".
class _Servidor {
  bool conInternet = true;
  final recibidas = <Map<String, dynamic>>[];
  int Function(Map<String, dynamic> cuerpo) estado = (_) => 200;

  MockClient get cliente => MockClient((peticion) async {
    if (!conInternet) throw http.ClientException('sin red');
    final cuerpo = jsonDecode(peticion.body) as Map<String, dynamic>;
    recibidas.add(cuerpo);
    final codigo = estado(cuerpo);
    final respuesta = codigo == 200
        ? {
            'evento': 'entrada',
            'mensaje': 'Ok',
            'entrada': '07:20',
            'persona': {'tipo': 'alumno', 'nombre': 'Ana Pérez', 'foto': null},
          }
        : {'message': 'No existe un carné con ese código.'};
    return http.Response(jsonEncode(respuesta), codigo, headers: {'content-type': 'application/json; charset=utf-8'});
  });
}

void main() {
  test('sin internet guarda la marca y al volver la envía con los segundos transcurridos', () async {
    final servidor = _Servidor()..conInternet = false;
    var ahora = DateTime(2026, 11, 23, 7, 20);
    final api = Api(baseUrl: 'http://x', cliente: servidor.cliente)..token = 't';
    final cola = ColaDeMarcas(api: api, almacen: AlmacenEnMemoria(), reloj: () => ahora);

    await cola.agregar('ANA01');
    ahora = ahora.add(const Duration(minutes: 1));
    await cola.agregar('LUIS01');
    await cola.enviar(); // sigue sin internet: no pasa nada
    expect(cola.pendientes, hasLength(2));

    servidor.conInternet = true;
    ahora = DateTime(2026, 11, 23, 7, 50);
    await cola.enviar();

    expect(cola.pendientes, isEmpty);
    expect(servidor.recibidas, [
      {'codigo': 'ANA01', 'hace_segundos': 1800},
      {'codigo': 'LUIS01', 'hace_segundos': 1740},
    ]);
  });

  test('lo pendiente sobrevive si se cierra la app', () async {
    final almacen = AlmacenEnMemoria();
    final api = Api(baseUrl: 'http://x', cliente: (_Servidor()..conInternet = false).cliente)..token = 't';

    await ColaDeMarcas(api: api, almacen: almacen).agregar('ANA01');
    final otraVez = ColaDeMarcas(api: api, almacen: almacen);
    await otraVez.enviar();

    expect(otraVez.pendientes.single.codigo, 'ANA01');
  });

  test('una marca que el servidor rechaza no bloquea las demás y queda para revisar', () async {
    final servidor = _Servidor()..estado = (cuerpo) => cuerpo['codigo'] == 'MALO' ? 422 : 200;
    final api = Api(baseUrl: 'http://x', cliente: servidor.cliente)..token = 't';
    final cola = ColaDeMarcas(api: api, almacen: AlmacenEnMemoria());

    await cola.agregar('MALO');
    await cola.agregar('ANA01');
    await cola.enviar();

    expect(cola.pendientes, isEmpty);
    expect(servidor.recibidas.map((c) => c['codigo']), ['MALO', 'ANA01']);
    expect(cola.rechazadas.single.codigo, 'MALO');
    expect(cola.rechazadas.single.motivo, 'No existe un carné con ese código.');
  });

  testWidgets('en portería, sin internet avisa "Guardada sin internet" y muestra cuántas faltan enviar', (tester) async {
    final servidor = _Servidor()..conInternet = false;
    final api = Api(baseUrl: 'http://x', cliente: servidor.cliente)..token = 't';
    final cola = ColaDeMarcas(api: api, almacen: AlmacenEnMemoria());

    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: PantallaEscaner(api: api, cola: cola, conCamara: false),
        ),
      ),
    );
    await tester.enterText(find.byType(TextField), 'ANA01');
    await tester.tap(find.text('Marcar'));
    await tester.pumpAndSettle();

    expect(find.text('Guardada sin internet'), findsOneWidget);
    expect(find.text('1 marca guardada sin internet'), findsOneWidget);

    // Vuelve el internet y se envía con "Enviar ya".
    servidor.conInternet = true;
    await tester.tap(find.text('Enviar ya'));
    await tester.pumpAndSettle();

    expect(find.text('1 marca guardada sin internet'), findsNothing);
    expect(servidor.recibidas.single['codigo'], 'ANA01');
    cola.detener();
  });
}
