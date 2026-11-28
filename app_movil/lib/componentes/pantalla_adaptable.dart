import 'package:material_ui/material_ui.dart';

/// Desde este ancho (tablets, teléfonos grandes en horizontal) el menú pasa de
/// la barra inferior a un riel lateral.
const double anchoDeTablet = 720;

/// Ancho máximo del contenido: en una tablet las listas y formularios no se
/// estiran de borde a borde, que es incómodo de leer.
const double anchoLegible = 960;

bool esPantallaAncha(BuildContext context) => MediaQuery.sizeOf(context).width >= anchoDeTablet;

/// Centra el contenido y limita su ancho en pantallas grandes. En un teléfono
/// no cambia nada.
class AnchoLegible extends StatelessWidget {
  const AnchoLegible({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    return Align(
      alignment: Alignment.topCenter,
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: anchoLegible),
        child: child,
      ),
    );
  }
}
