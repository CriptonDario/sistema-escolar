import 'package:material_ui/material_ui.dart';

import '../../componentes/pantalla_adaptable.dart';

import '../../componentes/apoderados.dart';
import '../../componentes/carga.dart';
import '../../componentes/tarjetas.dart';
import '../../nucleo/api.dart';
import '../../nucleo/tema.dart';
import 'ficha_alumno.dart';

/// Los alumnos del colegio organizados como en el panel web: nivel, grado y
/// sección, con cuántos hay en cada aula y cuántos siguen sin apoderado.
class PantallaAlumnosAdmin extends StatefulWidget {
  const PantallaAlumnosAdmin({super.key, required this.api});

  final Api api;

  @override
  State<PantallaAlumnosAdmin> createState() => _PantallaAlumnosAdminState();
}

class _PantallaAlumnosAdminState extends State<PantallaAlumnosAdmin> {
  final _busqueda = TextEditingController();

  @override
  void dispose() {
    _busqueda.dispose();
    super.dispose();
  }

  void _abrir(String titulo, Map<String, String> consulta) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => PantallaListaAlumnos(api: widget.api, titulo: titulo, consulta: consulta),
      ),
    );
  }

  void _buscar() {
    final texto = _busqueda.text.trim();
    if (texto.length < 2) {
      mostrarError(context, ErrorApi('Escribe al menos 2 letras.'));
      return;
    }
    _abrir('“$texto”', {'q': texto});
  }

  @override
  Widget build(BuildContext context) {
    return Carga<Map<String, dynamic>>(
      pedir: () async => ((await widget.api.get('admin/resumen')) as Map<String, dynamic>)['data'] as Map<String, dynamic>,
      construir: (context, resumen, _) {
        final niveles = (resumen['niveles'] as List).cast<Map<String, dynamic>>();

        return ListView(
          padding: const EdgeInsets.all(16),
          children: [
            TextField(
              controller: _busqueda,
              decoration: InputDecoration(
                labelText: 'Buscar alumno por nombre o código',
                suffixIcon: IconButton(tooltip: 'Buscar alumno', icon: const Icon(Icons.search), onPressed: _buscar),
              ),
              textInputAction: TextInputAction.search,
              onSubmitted: (_) => _buscar(),
            ),
            const SizedBox(height: 8),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                ActionChip(
                  avatar: const Icon(Icons.groups_outlined, size: 18),
                  label: Text('Todos (${resumen['total']})'),
                  onPressed: () => _abrir('Todos los alumnos', const {}),
                ),
                if ((resumen['sin_apoderado'] as int) > 0)
                  ActionChip(
                    avatar: const Icon(Icons.person_off_outlined, size: 18, color: Marca.primario),
                    label: Text('Sin apoderado (${resumen['sin_apoderado']})'),
                    onPressed: () => _abrir('Sin apoderado', const {'sin_apoderado': '1'}),
                  ),
                if ((resumen['sin_aula'] as int) > 0)
                  ActionChip(
                    avatar: const Icon(Icons.meeting_room_outlined, size: 18, color: Marca.aviso),
                    label: Text('Sin aula (${resumen['sin_aula']})'),
                    onPressed: () => _abrir('Sin aula', const {'seccion_id': 'ninguna'}),
                  ),
              ],
            ),
            for (final nivel in niveles) ...[
              TituloDeBloque('${nivel['etiqueta']} · ${nivel['total']}'),
              for (final grado in (nivel['grados'] as List).cast<Map<String, dynamic>>())
                Card(
                  margin: const EdgeInsets.only(bottom: 8),
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            Expanded(
                              child: Text(grado['nombre'] as String, style: const TextStyle(fontWeight: FontWeight.w700)),
                            ),
                            Text('${grado['total']} alumnos', style: const TextStyle(color: Marca.textoSuave)),
                          ],
                        ),
                        const SizedBox(height: 8),
                        Wrap(
                          spacing: 8,
                          runSpacing: 8,
                          children: [
                            for (final seccion in (grado['secciones'] as List).cast<Map<String, dynamic>>())
                              _BotonSeccion(
                                seccion: seccion,
                                alTocar: () => _abrir(seccion['aula'] as String, {'seccion_id': '${seccion['id']}'}),
                              ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ),
            ],
          ],
        );
      },
    );
  }
}

/// "A · 32" con un punto rojo si en esa sección hay alumnos sin apoderado.
class _BotonSeccion extends StatelessWidget {
  const _BotonSeccion({required this.seccion, required this.alTocar});

  final Map<String, dynamic> seccion;
  final VoidCallback alTocar;

  @override
  Widget build(BuildContext context) {
    final sinApoderado = seccion['sin_apoderado'] as int;

    return Semantics(
      button: true,
      label: '${seccion['aula']}: ${seccion['total']} alumnos${sinApoderado > 0 ? ', $sinApoderado sin apoderado' : ''}',
      excludeSemantics: true,
      child: OutlinedButton(
        style: OutlinedButton.styleFrom(minimumSize: const Size(64, 48), padding: const EdgeInsets.symmetric(horizontal: 14)),
        onPressed: alTocar,
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text('${seccion['nombre']}', style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
            const SizedBox(width: 6),
            Text('${seccion['total']}', style: const TextStyle(color: Marca.textoSuave)),
            if (sinApoderado > 0) ...[const SizedBox(width: 6), const Icon(Icons.circle, size: 8, color: Marca.primario)],
          ],
        ),
      ),
    );
  }
}

/// Una lista de alumnos (un aula, una búsqueda, los que no tienen apoderado),
/// de 50 en 50 con "Cargar más": liviana también en teléfonos básicos.
class PantallaListaAlumnos extends StatefulWidget {
  const PantallaListaAlumnos({super.key, required this.api, required this.titulo, required this.consulta});

  final Api api;
  final String titulo;
  final Map<String, String> consulta;

  @override
  State<PantallaListaAlumnos> createState() => _PantallaListaAlumnosState();
}

class _PantallaListaAlumnosState extends State<PantallaListaAlumnos> {
  final List<Map<String, dynamic>> _alumnos = [];
  int _pagina = 0;
  int _total = 0;
  bool _hayMas = true;
  bool _cargando = false;
  Object? _error;

  @override
  void initState() {
    super.initState();
    _cargarMas();
  }

  Future<void> _cargarMas({bool desdeCero = false}) async {
    if (_cargando) return;
    setState(() {
      _cargando = true;
      _error = null;
    });
    final pagina = desdeCero ? 1 : _pagina + 1;
    try {
      final datos = await widget.api.get(
        'admin/alumnos',
        consulta: {...widget.consulta, 'estado': 'activos', 'page': '$pagina'},
      ) as Map<String, dynamic>;
      final meta = datos['meta'] as Map<String, dynamic>? ?? const {};
      if (!mounted) return;
      setState(() {
        if (desdeCero) _alumnos.clear();
        _alumnos.addAll((datos['data'] as List).cast<Map<String, dynamic>>());
        _pagina = pagina;
        _total = (meta['total'] as int?) ?? _alumnos.length;
        _hayMas = pagina < ((meta['last_page'] as int?) ?? pagina);
      });
    } on Object catch (error) {
      if (mounted) setState(() => _error = error);
    } finally {
      if (mounted) setState(() => _cargando = false);
    }
  }

  Future<void> _abrirFicha(Map<String, dynamic> alumno) async {
    await Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => PantallaFichaAlumno(api: widget.api, alumnoId: alumno['id'] as int),
      ),
    );
    // Al volver, la lista refleja lo que se cambió en la ficha (apoderados).
    if (mounted) await _cargarMas(desdeCero: true);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(widget.titulo)),
      body: AnchoLegible(child: _cuerpo()),
    );
  }

  Widget _cuerpo() {
    if (_alumnos.isEmpty && _cargando) return const Center(child: CircularProgressIndicator());
    if (_alumnos.isEmpty && _error != null) {
      final error = _error;
      return Aviso(
        icono: Icons.cloud_off,
        texto: error is ErrorApi ? error.mensaje : 'No se pudo cargar.',
        accion: FilledButton.tonal(onPressed: () => _cargarMas(desdeCero: true), child: const Text('Reintentar')),
      );
    }
    if (_alumnos.isEmpty) return const Aviso(icono: Icons.search_off, texto: 'No hay alumnos que mostrar.');

    return RefreshIndicator(
      onRefresh: () => _cargarMas(desdeCero: true),
      child: ListView.builder(
        padding: const EdgeInsets.all(16),
        itemCount: _alumnos.length + 2,
        itemBuilder: (context, i) {
          if (i == 0) {
            return Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: Text('$_total ${_total == 1 ? 'alumno' : 'alumnos'}', style: const TextStyle(color: Marca.textoSuave)),
            );
          }
          if (i == _alumnos.length + 1) {
            if (!_hayMas) return const SizedBox(height: 24);
            return Padding(
              padding: const EdgeInsets.symmetric(vertical: 8),
              child: _cargando
                  ? const Center(child: CircularProgressIndicator())
                  : OutlinedButton(onPressed: _cargarMas, child: const Text('Cargar más')),
            );
          }
          return _FilaAlumno(alumno: _alumnos[i - 1], alTocar: () => _abrirFicha(_alumnos[i - 1]));
        },
      ),
    );
  }
}

class _FilaAlumno extends StatelessWidget {
  const _FilaAlumno({required this.alumno, required this.alTocar});

  final Map<String, dynamic> alumno;
  final VoidCallback alTocar;

  @override
  Widget build(BuildContext context) {
    final apoderados = apoderadosDe(alumno);

    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: ListTile(
        onTap: alTocar,
        title: Text('${alumno['apellidos']}, ${alumno['nombres']}', style: const TextStyle(fontWeight: FontWeight.w700)),
        subtitle: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text([alumno['codigo'], alumno['aula'] ?? 'Sin aula'].whereType<String>().join(' · ')),
            apoderados.isEmpty
                ? const Text(
                    'Sin apoderado',
                    style: TextStyle(color: Marca.primario, fontWeight: FontWeight.w600),
                  )
                : Text(apoderadosEnUnaLinea(apoderados), maxLines: 2, overflow: TextOverflow.ellipsis),
          ],
        ),
        trailing: const Icon(Icons.chevron_right),
      ),
    );
  }
}
