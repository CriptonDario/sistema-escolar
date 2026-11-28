import 'package:material_ui/material_ui.dart';
import 'package:url_launcher/url_launcher.dart';

import '../nucleo/tema.dart';

/// Abre el marcador del teléfono con ese número. Se puede reemplazar en las
/// pruebas para comprobar a quién se llamaría sin abrir nada.
Future<bool> Function(Uri) llamarPorTelefono = (numero) => launchUrl(numero);

/// Ícono de cada parentesco, para reconocerlo de un vistazo.
IconData iconoDeParentesco(String? parentesco) => switch (parentesco) {
  'madre' => Icons.woman,
  'padre' => Icons.man,
  _ => Icons.person,
};

/// Lista los apoderados ya en el orden en que llegan del servidor: madre, padre
/// y luego los demás.
List<Map<String, dynamic>> apoderadosDe(Map<String, dynamic>? datos) =>
    ((datos?['apoderados'] as List?) ?? const []).whereType<Map<String, dynamic>>().toList();

/// "Madre: Carmen Condori · Padre: Dario Moya", para una línea de texto.
String apoderadosEnUnaLinea(List<Map<String, dynamic>> apoderados) =>
    apoderados.map((a) => '${a['parentesco_etiqueta'] ?? 'Apoderado'}: ${a['nombres']}').join(' · ');

/// Quién puede recoger al alumno: cada padre, madre o apoderado con su celular
/// y un botón para llamarle. Si no tiene ninguno, lo advierte.
class QuienLoRecoge extends StatelessWidget {
  const QuienLoRecoge({super.key, required this.apoderados, this.titulo = 'Pueden recogerlo', this.alQuitar});

  final List<Map<String, dynamic>> apoderados;
  final String titulo;

  /// Solo en la ficha del administrador: desvincular a un apoderado.
  final void Function(Map<String, dynamic> apoderado)? alQuitar;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 14, 8, 8),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(titulo, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15)),
            const SizedBox(height: 4),
            if (apoderados.isEmpty)
              const Padding(
                padding: EdgeInsets.symmetric(vertical: 8),
                child: Row(
                  children: [
                    Icon(Icons.warning_amber_rounded, color: Marca.aviso),
                    SizedBox(width: 8),
                    Expanded(child: Text('No tiene padre, madre ni apoderado registrado. Avisa en secretaría.')),
                  ],
                ),
              )
            else
              for (final apoderado in apoderados)
                _FilaApoderado(apoderado: apoderado, alQuitar: alQuitar == null ? null : () => alQuitar!(apoderado)),
          ],
        ),
      ),
    );
  }
}

class _FilaApoderado extends StatelessWidget {
  const _FilaApoderado({required this.apoderado, this.alQuitar});

  final Map<String, dynamic> apoderado;
  final VoidCallback? alQuitar;

  @override
  Widget build(BuildContext context) {
    final telefono = (apoderado['telefono'] as String?) ?? '';
    final nombre = (apoderado['nombres'] as String?) ?? '';
    final parentesco = (apoderado['parentesco_etiqueta'] as String?) ?? 'Apoderado';

    return ListTile(
      contentPadding: EdgeInsets.zero,
      dense: true,
      leading: CircleAvatar(
        backgroundColor: const Color(0x1FFD0D0D),
        child: Icon(iconoDeParentesco(apoderado['parentesco'] as String?), color: Marca.primario),
      ),
      title: Text(nombre, style: const TextStyle(fontWeight: FontWeight.w700)),
      subtitle: Text(telefono.isEmpty ? parentesco : '$parentesco · $telefono'),
      trailing: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (telefono.isNotEmpty)
            IconButton(
              tooltip: 'Llamar a $nombre',
              icon: const Icon(Icons.call, color: Marca.exito),
              onPressed: () => llamarPorTelefono(Uri(scheme: 'tel', path: telefono)),
            ),
          if (alQuitar != null)
            IconButton(
              tooltip: 'Desvincular a $nombre',
              icon: const Icon(Icons.link_off, color: Marca.textoSuave),
              onPressed: alQuitar,
            ),
        ],
      ),
    );
  }
}
