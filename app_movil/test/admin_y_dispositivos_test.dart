import 'dart:convert';

import 'package:app_colegio/app.dart';
import 'package:app_colegio/componentes/apoderados.dart';
import 'package:app_colegio/nucleo/almacen.dart';
import 'package:app_colegio/nucleo/api.dart';
import 'package:app_colegio/nucleo/sesion.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';

/// La app del administrador y su funcionamiento en pantallas de distinto
/// tamaño: un teléfono básico con letra grande, uno normal y una tablet.

http.Response _json(Object cuerpo, [int estado = 200]) =>
    http.Response.bytes(utf8.encode(jsonEncode(cuerpo)), estado, headers: {'content-type': 'application/json; charset=utf-8'});

/// Servidor simulado del colegio, con un alumno al que se le pueden agregar y
/// quitar apoderados.
class _Colegio {
  final List<http.Request> pedidos = [];
  final List<Map<String, dynamic>> apoderados = [
    {'id': 1, 'nombres': 'Carmen Condori', 'telefono': '987654321', 'parentesco': 'madre', 'parentesco_etiqueta': 'Madre'},
  ];

  Map<String, dynamic> get _alumno => {
    'id': 9,
    'codigo': 'ALU0002',
    'nombres': 'Pepe',
    'apellidos': 'Moya Condori',
    'dni': '71115668',
    'aula': '1ro Primaria A',
    'activo': true,
    'usuario': null,
    'apoderados': apoderados,
  };

  Map<String, dynamic> cuerpo(String metodoYRuta) =>
      jsonDecode(pedidos.lastWhere((p) => '${p.method} ${p.url.path}' == metodoYRuta).body) as Map<String, dynamic>;

  http.Client get cliente => MockClient((peticion) async {
    pedidos.add(peticion);
    final ruta = '${peticion.method} ${peticion.url.path.replaceFirst('/api/v1/', '')}';

    return switch (ruta) {
      'POST auth/login' => _json({
        'token': 't',
        'perfil': {
          'id': 1,
          'nombre': 'Dirección',
          'usuario': 'admin',
          'rol': jsonDecode(peticion.body)['usuario'] == 'porteria' ? 'guardia' : 'admin',
          'debe_cambiar_clave': false,
        },
        'colegio': {'nombre': 'I.E.P. Rabí Olam'},
      }),
      'GET admin/resumen' => _json({
        'data': {
          'total': 3,
          'sin_apoderado': 1,
          'sin_aula': 0,
          'de_baja': 1,
          'niveles': [
            {
              'nivel': 'primaria',
              'etiqueta': 'Primaria',
              'total': 3,
              'sin_apoderado': 1,
              'grados': [
                {
                  'id': 1,
                  'nombre': '1ro Primaria',
                  'total': 3,
                  'sin_apoderado': 1,
                  'secciones': [
                    {'id': 5, 'nombre': 'A', 'aula': '1ro Primaria A', 'total': 3, 'sin_apoderado': 1},
                  ],
                },
              ],
            },
          ],
        },
      }),
      'GET asistencia/hoy' => _json({
        'fecha': '2026-11-21',
        'alumnos': {'total': 3, 'presentes': 2, 'tardanzas': 1, 'salieron': 0},
        'personal': {'total': 4, 'presentes': 4, 'tardanzas': 0, 'salieron': 1},
        'ultimas': <Object>[],
      }),
      'GET admin/alumnos' => _json({
        'data': [_alumno],
        'meta': {'total': 1, 'last_page': 1},
      }),
      'GET admin/alumnos/9' => _json({'data': _alumno}),
      'POST admin/alumnos/9/apoderados' => () {
        final datos = jsonDecode(peticion.body) as Map<String, dynamic>;
        final nuevo = {
          'id': 2,
          'nombres': datos['nombres'],
          'telefono': datos['telefono'],
          'parentesco': datos['parentesco'],
          'parentesco_etiqueta': 'Padre',
        };
        apoderados.add(nuevo);
        return _json({'data': nuevo, 'cuenta_nueva': true}, 201);
      }(),
      'DELETE admin/alumnos/9/apoderados/1' => () {
        apoderados.removeWhere((a) => a['id'] == 1);
        return _json({'message': 'Desvinculado.'});
      }(),
      'POST admin/permisos' => _json({
        'data': {'id': 1},
        'apoderados_avisados': 1,
      }, 201),
      _ => _json({'message': 'Ruta no simulada: $ruta'}, 404),
    };
  });
}

/// Abre la app en una pantalla del tamaño dado (en puntos lógicos) y con la
/// letra tan grande como la tenga configurada la persona.
Future<_Colegio> _abrir(WidgetTester tester, {required Size pantalla, double letra = 1.0, String usuario = 'admin'}) async {
  tester.view.devicePixelRatio = 2.0;
  tester.view.physicalSize = pantalla * 2.0;
  tester.platformDispatcher.textScaleFactorTestValue = letra;
  addTearDown(tester.view.reset);
  addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);

  final colegio = _Colegio();
  final sesion = Sesion(
    api: Api(baseUrl: 'https://colegio.test/api/v1', cliente: colegio.cliente),
    almacen: AlmacenEnMemoria(),
  );
  await sesion.restaurar();
  await tester.pumpWidget(AppColegio(sesion: sesion, conCamara: false));

  await tester.enterText(find.widgetWithText(TextFormField, 'Usuario, correo o teléfono'), usuario);
  await tester.enterText(find.widgetWithText(TextFormField, 'Contraseña'), 'Clave2026');
  // En una pantalla pequeña el botón queda más abajo: se desliza hasta él, como haría la persona.
  await tester.ensureVisible(find.text('Ingresar'));
  await tester.tap(find.text('Ingresar'));
  await tester.pumpAndSettle();
  return colegio;
}

/// Toca una pestaña del menú, esté abajo (teléfono) o al costado (tablet).
Future<void> _ir(WidgetTester tester, String pestana) async {
  final enBarra = find.descendant(of: find.byType(NavigationBar), matching: find.text(pestana));
  final enRiel = find.descendant(of: find.byType(NavigationRail), matching: find.text(pestana));
  await tester.tap(enBarra.evaluate().isNotEmpty ? enBarra : enRiel);
  await tester.pumpAndSettle();
}

const _telefonoBasico = Size(320, 568); // Pantallas pequeñas de 4", gama de entrada.
const _telefonoNormal = Size(412, 915);
const _tablet = Size(1280, 800); // Tablet de 10" en horizontal.

void main() {
  group('Administrador', () {
    testWidgets('el inicio muestra la asistencia de hoy y lo que falta atender', (tester) async {
      await _abrir(tester, pantalla: _telefonoNormal);

      expect(find.text('2/3'), findsOneWidget, reason: 'Alumnos que llegaron.');
      expect(find.text('4/4'), findsOneWidget, reason: 'Personal que llegó.');
      expect(find.text('1 sin padre, madre ni apoderado'), findsOneWidget);
      expect(find.text('Todos los alumnos tienen aula'), findsOneWidget);
      expect(find.text('Primaria'), findsOneWidget);
    });

    testWidgets('navega por grado y sección hasta la ficha, y agrega al padre', (tester) async {
      final colegio = await _abrir(tester, pantalla: _telefonoNormal);
      await _ir(tester, 'Alumnos');

      expect(find.text('1ro Primaria'), findsOneWidget);
      await tester.tap(find.widgetWithText(OutlinedButton, 'A'));
      await tester.pumpAndSettle();

      expect(colegio.pedidos.last.url.queryParameters, {'seccion_id': '5', 'estado': 'activos', 'page': '1'});
      expect(find.text('Moya Condori, Pepe'), findsOneWidget);
      expect(find.text('Madre: Carmen Condori'), findsOneWidget);

      await tester.tap(find.text('Moya Condori, Pepe'));
      await tester.pumpAndSettle();
      expect(find.text('Padres y apoderados'), findsOneWidget);
      expect(find.text('Madre · 987654321'), findsOneWidget);

      await tester.tap(find.text('Agregar padre, madre o apoderado'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Padre'));
      await tester.enterText(find.widgetWithText(TextField, 'Celular (su usuario en la app)'), '920 278 687');
      await tester.enterText(find.widgetWithText(TextField, 'Nombres y apellidos'), 'Dario Moya');
      await tester.tap(find.text('Guardar'));
      await tester.pumpAndSettle();

      expect(colegio.cuerpo('POST /api/v1/admin/alumnos/9/apoderados'), {
        'nombres': 'Dario Moya',
        'telefono': '920 278 687',
        'parentesco': 'padre',
      });
      expect(find.text('Dario Moya'), findsOneWidget, reason: 'La ficha se recarga con el nuevo apoderado.');
      expect(find.text('Padre · 920 278 687'), findsOneWidget);
    });

    testWidgets('desvincula a un apoderado tras confirmar y llama con un toque', (tester) async {
      final colegio = await _abrir(tester, pantalla: _telefonoNormal);
      final llamadas = <Uri>[];
      llamarPorTelefono = (numero) async {
        llamadas.add(numero);
        return true;
      };
      await _ir(tester, 'Alumnos');
      await tester.tap(find.widgetWithText(OutlinedButton, 'A'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Moya Condori, Pepe'));
      await tester.pumpAndSettle();

      await tester.tap(find.byTooltip('Llamar a Carmen Condori'));
      expect(llamadas, [Uri(scheme: 'tel', path: '987654321')]);

      await tester.tap(find.byTooltip('Desvincular a Carmen Condori'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Desvincular'));
      await tester.pumpAndSettle();

      expect(colegio.pedidos.any((p) => p.method == 'DELETE' && p.url.path.endsWith('/admin/alumnos/9/apoderados/1')), isTrue);
      expect(find.textContaining('No tiene padre, madre ni apoderado'), findsOneWidget);
    });

    testWidgets('da un permiso de salida para hoy', (tester) async {
      final colegio = await _abrir(tester, pantalla: _telefonoNormal);
      await _ir(tester, 'Alumnos');
      await tester.tap(find.text('Todos (3)'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Moya Condori, Pepe'));
      await tester.pumpAndSettle();

      await tester.tap(find.text('Dar permiso'));
      await tester.pumpAndSettle();
      await tester.enterText(find.widgetWithText(TextField, 'Motivo'), 'Cita médica');
      await tester.tap(find.text('Registrar y avisar'));
      await tester.pumpAndSettle();

      final permiso = colegio.cuerpo('POST /api/v1/admin/permisos');
      expect(permiso['alumno_id'], 9);
      expect(permiso['tipo'], 'salida_anticipada');
      expect(permiso['motivo'], 'Cita médica');
      expect(permiso['fecha'], matches(RegExp(r'^\d{4}-\d{2}-\d{2}$')));
      expect(permiso['hora'], matches(RegExp(r'^\d{2}:\d{2}$')));
      expect(find.text('Permiso registrado. Se avisó a sus apoderados.'), findsOneWidget);
    });

    testWidgets('el guardia no ve las pantallas del administrador', (tester) async {
      await _abrir(tester, pantalla: _telefonoNormal, usuario: 'porteria');

      expect(find.descendant(of: find.byType(NavigationBar), matching: find.text('Escanear')), findsOneWidget);
      expect(find.descendant(of: find.byType(NavigationBar), matching: find.text('Alumnos')), findsNothing);
      expect(find.descendant(of: find.byType(NavigationBar), matching: find.text('Inicio')), findsNothing);
    });
  });

  group('Dispositivos', () {
    testWidgets('en un teléfono básico con letra grande todo cabe sin desbordarse', (tester) async {
      // Un desborde ("overflowed by N pixels") hace fallar la prueba.
      await _abrir(tester, pantalla: _telefonoBasico, letra: 1.3);
      expect(find.byType(NavigationBar), findsOneWidget);

      for (final pestana in ['Alumnos', 'Escanear', 'Buscar', 'Hoy', 'Inicio']) {
        await _ir(tester, pestana);
      }
      await _ir(tester, 'Alumnos');
      await tester.tap(find.text('Todos (3)'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Moya Condori, Pepe'));
      await tester.pumpAndSettle();
      await tester.scrollUntilVisible(find.text('Agregar padre, madre o apoderado'), 120, scrollable: find.byType(Scrollable).last);
      await tester.ensureVisible(find.text('Agregar padre, madre o apoderado'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Agregar padre, madre o apoderado'));
      await tester.pumpAndSettle();
      expect(find.text('Guardar'), findsOneWidget);
    });

    testWidgets('en una tablet el menú va al costado y el contenido no se estira', (tester) async {
      await _abrir(tester, pantalla: _tablet);

      expect(find.byType(NavigationRail), findsOneWidget);
      expect(find.byType(NavigationBar), findsNothing);

      await _ir(tester, 'Alumnos');
      final busqueda = tester.getSize(find.widgetWithText(TextField, 'Buscar alumno por nombre o código'));
      expect(busqueda.width, lessThanOrEqualTo(960), reason: 'El contenido tiene un ancho legible.');
    });

    testWidgets('en un teléfono normal el menú va abajo', (tester) async {
      await _abrir(tester, pantalla: _telefonoNormal);

      expect(find.byType(NavigationBar), findsOneWidget);
      expect(find.byType(NavigationRail), findsNothing);
    });
  });
}
