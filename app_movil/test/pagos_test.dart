import 'dart:convert';

import 'package:app_colegio/nucleo/api.dart';
import 'package:app_colegio/pantallas/apoderado/pagar_pensiones.dart';
import 'package:app_colegio/pantallas/expediente/vistas.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';

/// El apoderado paga pensiones en línea y la app detecta el pago al instante.

http.Response _json(Object cuerpo, [int estado = 200]) =>
    http.Response.bytes(utf8.encode(jsonEncode(cuerpo)), estado, headers: {'content-type': 'application/json; charset=utf-8'});

class _Colegio {
  final List<http.Request> pedidos = [];
  bool pagoEnLinea = true;

  /// Cuántas veces la app preguntó por el cobro; a la tercera ya está pagado.
  int consultas = 0;
  bool pagado = false;

  Map<String, dynamic> get _estadoDeCuenta => {
    'anio': 2026,
    'total_pagado': pagado ? 750.0 : 250.0,
    'pensiones_vencidas': pagado ? 0 : 2,
    'pago_en_linea': pagoEnLinea,
    'monto_pension': 250,
    'pensiones': [
      {'mes': 3, 'nombre': 'Marzo', 'estado': 'pagada'},
      {'mes': 4, 'nombre': 'Abril', 'estado': pagado ? 'pagada' : 'vencida'},
      {'mes': 5, 'nombre': 'Mayo', 'estado': pagado ? 'pagada' : 'vencida'},
      {'mes': 6, 'nombre': 'Junio', 'estado': 'pendiente'},
    ],
    'pagos': <Object>[],
  };

  Map<String, dynamic> get _cobro => {
    'referencia': 'PEN-123',
    'estado': pagado ? 'pagado' : 'pendiente',
    'pagado': pagado,
    'monto': 500,
    'meses': [4, 5],
    'detalle': 'Pensión de abril y mayo de 2026',
    'recibos': pagado ? ['000041', '000042'] : <String>[],
  };

  http.Client get cliente => MockClient((peticion) async {
    pedidos.add(peticion);
    final ruta = '${peticion.method} ${peticion.url.path.replaceFirst('/api/v1/', '')}';
    return switch (ruta) {
      'GET hijos/3/pagos' => _json(_estadoDeCuenta),
      'POST hijos/3/pensiones/pagar' => _json({'url': 'https://www.mercadopago.com.pe/checkout/v1/redirect?pref_id=x', ..._cobro}, 201),
      'GET pagos-en-linea/PEN-123' => () {
        consultas++;
        if (consultas >= 3) pagado = true;
        return _json(_cobro);
      }(),
      _ => _json({'message': 'Ruta no simulada: $ruta'}, 404),
    };
  });

  int vecesPedido(String ruta) => pedidos.where((p) => '${p.method} ${p.url.path.replaceFirst('/api/v1/', '')}' == ruta).length;
}

Future<_Colegio> _abrirPagos(WidgetTester tester, {bool pagoEnLinea = true}) async {
  tester.view.physicalSize = const Size(1080, 2400);
  tester.view.devicePixelRatio = 2.5;
  addTearDown(tester.view.reset);

  final colegio = _Colegio()..pagoEnLinea = pagoEnLinea;
  final api = Api(baseUrl: 'https://colegio.test/api/v1', cliente: colegio.cliente);
  await tester.pumpWidget(
    MaterialApp(
      home: Scaffold(
        body: VistaPagos(api: api, prefijo: 'hijos/3'),
      ),
    ),
  );
  await tester.pumpAndSettle();
  return colegio;
}

/// Toca "Pagar" y deja que se abra la pantalla de espera. No se usa
/// pumpAndSettle: la espera muestra un indicador que gira sin parar.
Future<void> _pagar(WidgetTester tester) async {
  await tester.ensureVisible(find.text('Pagar S/ 500.00'));
  await tester.pump();
  await tester.tap(find.text('Pagar S/ 500.00'));
  for (var i = 0; i < 5; i++) {
    await tester.pump(const Duration(milliseconds: 50));
  }
  await tester.pump(const Duration(milliseconds: 400)); // la transición de pantalla
}

void main() {
  late List<Uri> abiertas;

  setUp(() {
    abiertas = [];
    abrirPasarelaDePago = (direccion) async {
      abiertas.add(direccion);
      return true;
    };
    intervaloDeConsultaDePago = const Duration(milliseconds: 100);
  });

  testWidgets('los meses vencidos vienen marcados y se puede agregar otro', (tester) async {
    await _abrirPagos(tester);

    expect(find.text('Pagar en línea'), findsOneWidget);
    expect(find.text('Abril (vencida)'), findsOneWidget);
    expect(find.widgetWithText(FilterChip, 'Junio'), findsOneWidget);
    expect(find.widgetWithText(FilterChip, 'Marzo'), findsNothing, reason: 'Un mes pagado no se ofrece.');
    expect(find.text('Pagar S/ 500.00'), findsOneWidget);

    await tester.tap(find.widgetWithText(FilterChip, 'Junio'));
    await tester.pump();
    expect(find.text('Pagar S/ 750.00'), findsOneWidget);

    for (final mes in ['Abril (vencida)', 'Mayo (vencida)', 'Junio']) {
      await tester.tap(find.widgetWithText(FilterChip, mes));
    }
    await tester.pump();
    expect(find.text('Marca al menos un mes'), findsOneWidget);
  });

  testWidgets('paga, espera y ve el pago confirmado al instante', (tester) async {
    intervaloDeConsultaDePago = const Duration(seconds: 1);
    final colegio = await _abrirPagos(tester);

    await _pagar(tester);

    final pedido = colegio.pedidos.lastWhere((p) => p.method == 'POST');
    expect(jsonDecode(pedido.body), {
      'meses': [4, 5],
    });
    expect(abiertas.single.host, 'www.mercadopago.com.pe');
    expect(find.text('Esperando la confirmación del pago…'), findsOneWidget);

    // La app pregunta sola cada pocos segundos; a la tercera, el pago llegó.
    for (var i = 0; i < 3; i++) {
      await tester.pump(const Duration(seconds: 1));
    }
    await tester.pump();

    expect(find.text('¡Pago recibido!'), findsOneWidget);
    expect(find.text('Pensión de abril y mayo de 2026 · S/ 500.00'), findsOneWidget);
    expect(find.text('Recibo N.° 000041, 000042'), findsOneWidget);
    expect(colegio.consultas, 3, reason: 'Deja de preguntar en cuanto se confirma.');

    await tester.tap(find.text('Listo'));
    await tester.pumpAndSettle();

    // Al volver, el estado de cuenta ya está al día.
    expect(colegio.vecesPedido('GET hijos/3/pagos'), 2);
    expect(find.text('Pensiones al día'), findsOneWidget);

    // Junio sigue pendiente: la tarjeta lo ofrece, sin arrastrar los meses ya pagados.
    expect(find.widgetWithText(FilterChip, 'Junio'), findsOneWidget);
    expect(find.widgetWithText(FilterChip, 'Abril (vencida)'), findsNothing);
    expect(find.text('Marca al menos un mes'), findsOneWidget);
    expect(find.text('Pagar S/ 500.00'), findsNothing);
  });

  testWidgets('al volver del navegador pregunta en ese mismo momento', (tester) async {
    intervaloDeConsultaDePago = const Duration(hours: 1); // Sin preguntas automáticas.
    final colegio = await _abrirPagos(tester);
    colegio.consultas = 2; // La próxima respuesta ya trae el pago.

    await _pagar(tester);
    expect(find.text('Esperando la confirmación del pago…'), findsOneWidget);

    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.paused);
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    await tester.pump();
    await tester.pump();

    expect(find.text('¡Pago recibido!'), findsOneWidget);
  });

  testWidgets('sin pago en línea solo se muestra el estado de cuenta', (tester) async {
    await _abrirPagos(tester, pagoEnLinea: false);

    expect(find.text('Pagar en línea'), findsNothing);
    expect(find.text('2 pensión(es) vencida(s)'), findsOneWidget);
  });
}
