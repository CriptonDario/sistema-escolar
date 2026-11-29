import 'package:material_ui/material_ui.dart';
import 'package:url_launcher/url_launcher.dart';

import '../nucleo/api.dart';
import '../nucleo/perfil.dart';
import '../nucleo/tema.dart';

/// Los módulos del panel del colegio, a un toque. Se abren en el navegador,
/// donde está la gestión completa (la primera vez pide iniciar sesión).
class PantallaGestion extends StatelessWidget {
  const PantallaGestion({super.key, required this.api, required this.rol, this.abrirEnlace});

  final Api api;
  final Rol rol;

  /// Se cambia en las pruebas.
  final Future<bool> Function(Uri)? abrirEnlace;

  /// La dirección del panel: la del servidor sin "/api/v1".
  Uri direccion(String ruta) {
    final raiz = api.baseUrl.replaceFirst(RegExp(r'/api/v1/?$'), '');
    final uri = Uri.parse('$raiz/$ruta');
    return uri.hasScheme ? uri : Uri.base.resolveUri(uri);
  }

  static const _todos = <String, List<(String, String, IconData)>>{
    'Asistencia y acceso': [
      ('Historial', 'historial', Icons.history),
      ('Permisos', 'permisos', Icons.fact_check_outlined),
      ('Visitantes', 'visitas', Icons.badge_outlined),
      ('Bitácora', 'incidencias', Icons.menu_book),
      ('Apoderados', 'apoderados', Icons.family_restroom),
    ],
    'Gestión académica': [
      ('Alumnos', 'alumnos', Icons.school_outlined),
      ('Personal', 'personal', Icons.groups_outlined),
      ('Grados', 'grados', Icons.account_tree_outlined),
      ('Matrículas', 'matriculas', Icons.how_to_reg),
      ('Materias', 'materias', Icons.auto_stories_outlined),
      ('Docentes', 'asignaciones', Icons.co_present_outlined),
      ('Notas', 'notas', Icons.grading),
      ('Horarios', 'horarios', Icons.calendar_month),
      ('Tareas', 'tareas', Icons.edit_note),
      ('Conducta', 'conducta', Icons.emoji_events_outlined),
      ('Comunicados', 'comunicados', Icons.campaign_outlined),
    ],
    'Administración': [
      ('Pagos', 'pagos', Icons.payments_outlined),
      ('Conceptos', 'conceptos', Icons.sell_outlined),
      ('Gastos', 'gastos', Icons.receipt_long_outlined),
      ('Inventario', 'inventario', Icons.inventory_2_outlined),
    ],
    'Sistema': [
      ('Usuarios', 'usuarios', Icons.manage_accounts_outlined),
      ('Panel completo', 'panel', Icons.open_in_browser),
    ],
  };

  /// Dirección solo consulta: ve lo mismo que en el panel web.
  static const _deDireccion = <String, List<(String, String, IconData)>>{
    'Consulta': [
      ('Historial', 'historial', Icons.history),
      ('Bitácora', 'incidencias', Icons.menu_book),
      ('Panel completo', 'panel', Icons.open_in_browser),
    ],
  };

  Future<void> _abrir(BuildContext context, String ruta) async {
    final avisos = ScaffoldMessenger.of(context);
    final abrir = abrirEnlace ?? (Uri u) => launchUrl(u, mode: LaunchMode.externalApplication);
    var bien = false;
    try {
      bien = await abrir(direccion(ruta));
    } catch (_) {
      bien = false;
    }
    if (!bien) {
      avisos.showSnackBar(const SnackBar(content: Text('No se pudo abrir el navegador.')));
    }
  }

  @override
  Widget build(BuildContext context) {
    final modulos = rol == Rol.admin ? _todos : _deDireccion;
    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        const Text('Toca un módulo. Se abre en el navegador.', style: TextStyle(color: Marca.textoSuave, fontSize: 15)),
        for (final grupo in modulos.entries) ...[
          Padding(
            padding: const EdgeInsets.only(top: 18, bottom: 10),
            child: Semantics(
              header: true,
              child: Text(
                grupo.key,
                style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800, color: Marca.texto),
              ),
            ),
          ),
          LayoutBuilder(
            builder: (context, medidas) {
              // Con letra grande, menos columnas para que nada se corte.
              final columnas = MediaQuery.textScalerOf(context).scale(14) > 18 ? 2 : 3;
              final ancho = (medidas.maxWidth - 10 * (columnas - 1)) / columnas;
              return Wrap(
                spacing: 10,
                runSpacing: 10,
                children: [
                  for (final (titulo, ruta, icono) in grupo.value)
                    SizedBox(
                      width: ancho.floorToDouble(),
                      child: _Modulo(titulo: titulo, icono: icono, alTocar: () => _abrir(context, ruta)),
                    ),
                ],
              );
            },
          ),
        ],
      ],
    );
  }
}

class _Modulo extends StatelessWidget {
  const _Modulo({required this.titulo, required this.icono, required this.alTocar});

  final String titulo;
  final IconData icono;
  final VoidCallback alTocar;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      button: true,
      child: Material(
        color: Colors.white,
        borderRadius: BorderRadius.circular(14),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: alTocar,
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: 16, horizontal: 4),
            child: Column(
              children: [
                Icon(icono, color: Marca.primario, size: 30),
                const SizedBox(height: 8),
                Text(
                  titulo,
                  textAlign: TextAlign.center,
                  style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w600, color: Marca.texto),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
