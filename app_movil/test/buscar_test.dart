import 'dart:convert';

import 'package:app_colegio/nucleo/api.dart';
import 'package:app_colegio/pantallas/puerta/buscar.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';

void main() {
  testWidgets('buscar muestra la persona encontrada', (tester) async {
    final cliente = MockClient((req) async => http.Response(
          jsonEncode({
            'personas': [
              {'tipo': 'alumno', 'codigo': 'DEMO-ALU1', 'nombre': 'Ana Pérez Demo', 'detalle': '2do Secundaria A', 'foto': null, 'entrada': null, 'salida': null},
            ],
          }),
          200,
          headers: {'content-type': 'application/json; charset=utf-8'},
        ));
    final api = Api(baseUrl: 'http://x/api/v1', cliente: cliente);

    await tester.pumpWidget(MaterialApp(home: Scaffold(body: PantallaBuscar(api: api))));
    await tester.enterText(find.byType(TextField), 'ana');
    await tester.tap(find.byIcon(Icons.search));
    await tester.pumpAndSettle();

    expect(find.text('Ana Pérez Demo'), findsOneWidget);
  });
}
