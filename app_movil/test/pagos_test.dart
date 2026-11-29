import 'dart:convert';

import 'package:app_colegio/nucleo/api.dart';
import 'package:app_colegio/pantallas/expediente/vistas.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';

Future<void> mostrar(WidgetTester tester, Map<String, dynamic> datos) async {
  final api = Api(
    baseUrl: 'https://colegio.test/api/v1',
    cliente: MockClient((_) async => http.Response.bytes(utf8.encode(jsonEncode(datos)), 200, headers: {'content-type': 'application/json'})),
  );
  await tester.pumpWidget(
    MaterialApp(
      home: Scaffold(body: VistaPagos(api: api, prefijo: 'hijos/1')),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  final base = {'anio': 2026, 'total_pagado': 0, 'pagos': <Object>[], 'pensiones_vencidas': 0};

  testWidgets('Antes del inicio del control no hay deudas ni "al día"', (tester) async {
    await mostrar(tester, {...base, 'pensiones': <Object>[], 'pensiones_desde': 'marzo de 2027'});
    expect(find.text('El control de pensiones empieza en marzo de 2027'), findsOneWidget);
    expect(find.textContaining('vencida'), findsNothing);
    expect(find.text('Pensiones al día'), findsNothing);
  });

  testWidgets('Con pagos anteriores los muestra y avisa desde cuándo se controla', (tester) async {
    await mostrar(tester, {
      ...base,
      'pensiones': [
        {'mes': 4, 'nombre': 'Abril', 'estado': 'pagada'},
      ],
      'pensiones_desde': 'marzo de 2027',
    });
    expect(find.text('Abril'), findsOneWidget);
    expect(find.text('El control de pensiones empieza en marzo de 2027.'), findsOneWidget);
  });

  testWidgets('Un servidor sin ese dato sigue funcionando', (tester) async {
    await mostrar(tester, {
      ...base,
      'pensiones': [
        {'mes': 3, 'nombre': 'Marzo', 'estado': 'vencida'},
      ],
      'pensiones_vencidas': 1,
    });
    expect(find.text('1 pensión vencida'), findsOneWidget);
  });
}
