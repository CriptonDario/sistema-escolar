import 'package:material_ui/material_ui.dart';

import '../../componentes/carga.dart';
import '../../componentes/tarjetas.dart';
import '../../nucleo/api.dart';
import '../../nucleo/tema.dart';
import 'alumnos.dart';

/// Inicio del administrador: cómo está el colegio hoy (asistencia) y qué falta
/// atender (alumnos sin apoderado o sin aula). Pide los dos resúmenes a la vez.
class PantallaInicioAdmin extends StatelessWidget {
  const PantallaInicioAdmin({super.key, required this.api});

  final Api api;

  void _abrirLista(BuildContext context, String titulo, Map<String, String> consulta) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => PantallaListaAlumnos(api: api, titulo: titulo, consulta: consulta),
      ),
    );
  }

  Future<(Map<String, dynamic>, Map<String, dynamic>)> _pedir() async {
    final (resumen, hoy) = await (api.get('admin/resumen'), api.get('asistencia/hoy')).wait;
    return ((resumen as Map<String, dynamic>)['data'] as Map<String, dynamic>, hoy as Map<String, dynamic>);
  }

  @override
  Widget build(BuildContext context) {
    return Carga<(Map<String, dynamic>, Map<String, dynamic>)>(
      pedir: _pedir,
      construir: (context, datos, _) {
        final (resumen, hoy) = datos;
        final alumnosHoy = hoy['alumnos'] as Map<String, dynamic>;
        final personalHoy = hoy['personal'] as Map<String, dynamic>;
        final sinApoderado = resumen['sin_apoderado'] as int;
        final sinAula = resumen['sin_aula'] as int;

        return ListView(
          padding: const EdgeInsets.all(16),
          children: [
            const TituloDeBloque('Asistencia de hoy'),
            _TarjetaDeNumeros(
              titulo: 'Alumnos',
              numeros: [
                ('${alumnosHoy['presentes']}/${alumnosHoy['total']}', 'Llegaron', Marca.exito),
                ('${alumnosHoy['tardanzas']}', 'Tardanzas', Marca.aviso),
                ('${alumnosHoy['salieron']}', 'Salieron', Marca.info),
              ],
            ),
            const SizedBox(height: 12),
            _TarjetaDeNumeros(
              titulo: 'Personal',
              numeros: [
                ('${personalHoy['presentes']}/${personalHoy['total']}', 'Llegaron', Marca.exito),
                ('${personalHoy['tardanzas']}', 'Tardanzas', Marca.aviso),
                ('${personalHoy['salieron']}', 'Salieron', Marca.info),
              ],
            ),
            const TituloDeBloque('Alumnos'),
            _TarjetaDeNumeros(
              titulo: 'Matrícula',
              numeros: [('${resumen['total']}', 'Activos', Marca.texto), ('${resumen['de_baja']}', 'De baja', Marca.textoSuave)],
            ),
            const SizedBox(height: 12),
            _PorAtender(
              icono: Icons.person_off_outlined,
              texto: sinApoderado == 0 ? 'Todos los alumnos tienen apoderado' : '$sinApoderado sin padre, madre ni apoderado',
              alerta: sinApoderado > 0,
              alTocar: sinApoderado > 0 ? () => _abrirLista(context, 'Sin apoderado', {'sin_apoderado': '1'}) : null,
            ),
            const SizedBox(height: 8),
            _PorAtender(
              icono: Icons.meeting_room_outlined,
              texto: sinAula == 0 ? 'Todos los alumnos tienen aula' : '$sinAula sin aula asignada',
              alerta: sinAula > 0,
              alTocar: sinAula > 0 ? () => _abrirLista(context, 'Sin aula', {'seccion_id': 'ninguna'}) : null,
            ),
            const TituloDeBloque('Por nivel'),
            for (final nivel in (resumen['niveles'] as List).cast<Map<String, dynamic>>())
              Card(
                margin: const EdgeInsets.only(bottom: 8),
                child: ListTile(
                  title: Text(nivel['etiqueta'] as String, style: const TextStyle(fontWeight: FontWeight.w700)),
                  subtitle: Text('${(nivel['grados'] as List).length} grados'),
                  trailing: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      if ((nivel['sin_apoderado'] as int) > 0) ...[
                        Etiqueta('${nivel['sin_apoderado']} sin apoderado', color: Marca.primario),
                        const SizedBox(width: 8),
                      ],
                      Text('${nivel['total']}', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
                    ],
                  ),
                ),
              ),
          ],
        );
      },
    );
  }
}

class _TarjetaDeNumeros extends StatelessWidget {
  const _TarjetaDeNumeros({required this.titulo, required this.numeros});

  final String titulo;
  final List<(String, String, Color)> numeros;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(titulo, style: const TextStyle(fontWeight: FontWeight.w800)),
            const SizedBox(height: 12),
            Row(
              children: [for (final (valor, rotulo, color) in numeros) Indicador(valor: valor, rotulo: rotulo, color: color)],
            ),
          ],
        ),
      ),
    );
  }
}

class _PorAtender extends StatelessWidget {
  const _PorAtender({required this.icono, required this.texto, required this.alerta, this.alTocar});

  final IconData icono;
  final String texto;
  final bool alerta;
  final VoidCallback? alTocar;

  @override
  Widget build(BuildContext context) {
    final color = alerta ? Marca.primario : Marca.exito;
    return Card(
      child: ListTile(
        leading: Icon(alerta ? icono : Icons.check_circle_outline, color: color),
        title: Text(
          texto,
          style: TextStyle(fontWeight: FontWeight.w600, color: alerta ? Marca.texto : Marca.textoSuave),
        ),
        trailing: alTocar == null ? null : const Icon(Icons.chevron_right),
        onTap: alTocar,
      ),
    );
  }
}
