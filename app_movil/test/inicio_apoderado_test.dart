import 'dart:convert';

import 'package:app_colegio/nucleo/api.dart';
import 'package:app_colegio/pantallas/apoderado/inicio_apoderado.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';

Map<String, dynamic> _hijo(int id, String nombre, Map<String, dynamic>? hoy) => {
  'id': id,
  'codigo': 'C$id',
  'nombres': nombre,
  'apellidos': 'Pérez',
  'aula': '2do Secundaria A',
  'foto': null,
  'apoderados': <Object>[],
  'hoy': hoy,
};

Future<void> _abrir(WidgetTester tester, {required List<Map<String, dynamic>> hijos, required DateTime ahora, int noLeidos = 0}) async {
  tester.view.physicalSize = const Size(1080, 2400);
  tester.view.devicePixelRatio = 2.5;
  addTearDown(tester.view.reset);

  final api = Api(
    baseUrl: 'http://x/api/v1',
    cliente: MockClient((peticion) async {
      final cuerpo = peticion.url.path.endsWith('/hijos')
          ? {'data': hijos}
          : {
              'no_leidos': noLeidos,
              'mensajes': [
                {'id': 1, 'tipo': 'tarea', 'titulo': 'Nueva tarea de Matemática', 'fecha': '2026-11-23T08:10:00-05:00', 'leido': false},
              ],
            };
      return http.Response.bytes(utf8.encode(jsonEncode(cuerpo)), 200, headers: {'content-type': 'application/json; charset=utf-8'});
    }),
  )..token = 't';

  await tester.pumpWidget(
    MaterialApp(
      home: Scaffold(
        body: PantallaInicioApoderado(api: api, colegio: 'Rabí Olam', nombre: 'Carmen Ruiz', reloj: () => ahora),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  final lunes = DateTime(2026, 11, 23, 8, 30);

  testWidgets('saluda y muestra cómo va el día de cada hijo', (tester) async {
    await _abrir(
      tester,
      ahora: lunes,
      noLeidos: 2,
      hijos: [
        _hijo(1, 'Ana', {'entrada': '07:22', 'salida': null, 'estado': 'puntual'}),
        _hijo(2, 'Diego', {'entrada': '07:48', 'salida': null, 'estado': 'tarde'}),
        _hijo(3, 'Lucía', {'entrada': '07:10', 'salida': '13:30', 'estado': 'puntual'}),
        _hijo(4, 'Mateo', null),
      ],
    );

    expect(find.text('Buenos días, Carmen'), findsOneWidget);
    expect(find.text('Lunes 23 de noviembre'), findsOneWidget);
    expect(find.text('Entró a las 07:22 · Puntual'), findsOneWidget);
    expect(find.text('Llegó tarde · Entró a las 07:48'), findsOneWidget);
    expect(find.text('Salió a las 13:30 · Entró 07:10'), findsOneWidget);
    expect(find.text('Aún no registra su entrada'), findsOneWidget);
    // Las iniciales, a falta de foto.
    expect(find.text('AP'), findsOneWidget);
    // Los últimos avisos.
    expect(find.text('Nueva tarea de Matemática'), findsOneWidget);
    expect(find.text('2 sin leer'), findsOneWidget);
  });

  testWidgets('el fin de semana no alarma con "aún no registra"', (tester) async {
    await _abrir(tester, ahora: DateTime(2026, 11, 22, 17), hijos: [_hijo(1, 'Ana', null)]);

    expect(find.text('Buenas tardes, Carmen'), findsOneWidget);
    expect(find.text('Hoy no hay clases'), findsOneWidget);
    expect(find.text('Aún no registra su entrada'), findsNothing);
  });

  testWidgets('sin hijos vinculados explica qué hacer', (tester) async {
    await _abrir(tester, ahora: lunes, hijos: []);

    expect(find.textContaining('todavía no tiene alumnos vinculados'), findsOneWidget);
  });
}
