import 'package:app_colegio/nucleo/api.dart';
import 'package:app_colegio/nucleo/perfil.dart';
import 'package:app_colegio/pantallas/gestion.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';

void main() {
  for (final escala in [1.0, 2.0]) {
    testWidgets('Gestión abre el módulo en el panel (letra x$escala)', (tester) async {
      tester.view.physicalSize = const Size(360, 3000);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      Uri? abierta;
      await tester.pumpWidget(
        MaterialApp(
          home: MediaQuery(
            data: MediaQueryData(size: const Size(360, 3000), textScaler: TextScaler.linear(escala)),
            child: Scaffold(
              body: PantallaGestion(
                api: Api(baseUrl: 'https://colegio.test/api/v1'),
                rol: Rol.admin,
                abrirEnlace: (u) async {
                  abierta = u;
                  return true;
                },
              ),
            ),
          ),
        ),
      );
      await tester.tap(find.text('Pagos'));
      await tester.pump();
      expect(abierta.toString(), 'https://colegio.test/pagos');
    });
  }
}
