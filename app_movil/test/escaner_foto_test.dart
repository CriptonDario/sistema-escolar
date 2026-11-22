import 'dart:convert';

import 'package:app_colegio/nucleo/almacen.dart';
import 'package:app_colegio/nucleo/api.dart';
import 'package:app_colegio/nucleo/cola_marcas.dart';
import 'package:app_colegio/pantallas/puerta/escaner.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';

/// Marca un código y devuelve la cola, para apagarla al final de la prueba.
Future<ColaDeMarcas> _marcar(WidgetTester tester, {String? foto}) async {
  final api = Api(
    baseUrl: 'http://x/api/v1',
    cliente: MockClient(
      (_) async => http.Response(
        jsonEncode({
          'evento': 'entrada',
          'registrado': true,
          'mensaje': 'Ana Pérez Demo. Entrada: 07:20',
          'entrada': '07:20',
          'salida': null,
          'persona': {'tipo': 'alumno', 'codigo': 'ANA01', 'nombre': 'Ana Pérez Demo', 'detalle': '2do Secundaria A', 'foto': foto},
        }),
        200,
        headers: {'content-type': 'application/json; charset=utf-8'},
      ),
    ),
  )..token = 'abc';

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
  return cola;
}

void main() {
  testWidgets('sin foto, la portería ve las iniciales y el aviso "Sin foto"', (tester) async {
    final cola = await _marcar(tester);

    expect(find.text('AP'), findsOneWidget);
    expect(find.text('Sin foto'), findsOneWidget);
    expect(find.text('Ana Pérez Demo. Entrada: 07:20'), findsOneWidget);
    cola.detener();
  });

  testWidgets('con foto, la pide con el token de la sesión', (tester) async {
    final cola = await _marcar(tester, foto: 'http://x/api/v1/alumnos/1/foto?v=1');

    final imagen = tester.widget<Image>(find.byType(Image));
    final proveedor = imagen.image as NetworkImage;
    expect(proveedor.url, 'http://x/api/v1/alumnos/1/foto?v=1');
    expect(proveedor.headers?['Authorization'], 'Bearer abc');
    cola.detener();
  });
}
