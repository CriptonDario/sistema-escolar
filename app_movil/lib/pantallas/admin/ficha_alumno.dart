import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

import '../../componentes/pantalla_adaptable.dart';

import '../../componentes/apoderados.dart';
import '../../componentes/carga.dart';
import '../../componentes/tarjetas.dart';
import '../../nucleo/api.dart';
import '../../nucleo/tema.dart';

/// La ficha de un alumno para el administrador: sus datos, quiénes son sus
/// padres o apoderados (llamar, agregar, desvincular) y dar un permiso.
class PantallaFichaAlumno extends StatefulWidget {
  const PantallaFichaAlumno({super.key, required this.api, required this.alumnoId});

  final Api api;
  final int alumnoId;

  @override
  State<PantallaFichaAlumno> createState() => _PantallaFichaAlumnoState();
}

class _PantallaFichaAlumnoState extends State<PantallaFichaAlumno> {
  final _carga = GlobalKey<CargaState<Map<String, dynamic>>>();

  Future<void> _recargar() async => _carga.currentState?.recargar();

  Future<void> _agregarApoderado() async {
    final agregado = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => _FormularioApoderado(api: widget.api, alumnoId: widget.alumnoId),
    );
    if (agregado == true) await _recargar();
  }

  Future<void> _quitar(Map<String, dynamic> apoderado) async {
    final confirma = await showDialog<bool>(
      context: context,
      builder: (contexto) => AlertDialog(
        title: const Text('¿Desvincular?'),
        content: Text('${apoderado['nombres']} dejará de ver a este alumno en la app. Su cuenta no se borra.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(contexto, false), child: const Text('Cancelar')),
          TextButton(onPressed: () => Navigator.pop(contexto, true), child: const Text('Desvincular')),
        ],
      ),
    );
    if (confirma != true || !mounted) return;

    try {
      await widget.api.delete('admin/alumnos/${widget.alumnoId}/apoderados/${apoderado['id']}');
      if (!mounted) return;
      mostrarExito(context, 'Desvinculado.');
      await _recargar();
    } on Object catch (error) {
      if (mounted) mostrarError(context, error);
    }
  }

  Future<void> _darPermiso() async {
    final registrado = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => _FormularioPermiso(api: widget.api, alumnoId: widget.alumnoId),
    );
    if (registrado == true && mounted) mostrarExito(context, 'Permiso registrado. Se avisó a sus apoderados.');
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Ficha del alumno')),
      body: AnchoLegible(
        child: Carga<Map<String, dynamic>>(
          key: _carga,
          pedir: () async =>
              ((await widget.api.get('admin/alumnos/${widget.alumnoId}')) as Map<String, dynamic>)['data'] as Map<String, dynamic>,
          construir: (context, alumno, _) {
            final activo = alumno['activo'] as bool? ?? true;

            return ListView(
              padding: const EdgeInsets.all(16),
              children: [
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(16),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            const CircleAvatar(
                              radius: 26,
                              backgroundColor: Color(0x1FFD0D0D),
                              child: Icon(Icons.school, color: Marca.primario),
                            ),
                            const SizedBox(width: 12),
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    '${alumno['apellidos']}, ${alumno['nombres']}',
                                    style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800),
                                  ),
                                  Text((alumno['aula'] as String?) ?? 'Sin aula', style: const TextStyle(color: Marca.textoSuave)),
                                ],
                              ),
                            ),
                            if (!activo) const Etiqueta('De baja', color: Marca.textoSuave),
                          ],
                        ),
                        const Divider(height: 24),
                        _Dato('Código del carné', alumno['codigo'] as String?),
                        _Dato('DNI', alumno['dni'] as String?),
                        _Dato('Usuario en la app', alumno['usuario'] as String?),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 12),
                QuienLoRecoge(titulo: 'Padres y apoderados', apoderados: apoderadosDe(alumno), alQuitar: _quitar),
                const SizedBox(height: 12),
                FilledButton.icon(
                  onPressed: _agregarApoderado,
                  icon: const Icon(Icons.person_add_alt_1),
                  label: const Text('Agregar padre, madre o apoderado'),
                ),
                if (activo) ...[
                  const SizedBox(height: 8),
                  OutlinedButton.icon(
                    style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(48)),
                    onPressed: _darPermiso,
                    icon: const Icon(Icons.assignment_turned_in_outlined),
                    label: const Text('Dar permiso'),
                  ),
                ],
              ],
            );
          },
        ),
      ),
    );
  }
}

class _Dato extends StatelessWidget {
  const _Dato(this.rotulo, this.valor);

  final String rotulo;
  final String? valor;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 140,
            child: Text(rotulo, style: const TextStyle(color: Marca.textoSuave)),
          ),
          Expanded(
            child: Text(valor == null || valor!.isEmpty ? '—' : valor!, style: const TextStyle(fontWeight: FontWeight.w600)),
          ),
        ],
      ),
    );
  }
}

/// Vincular a un padre, madre o apoderado por su celular. Si ese celular ya es
/// de un apoderado (un hermano), basta el celular: se reutiliza su cuenta.
class _FormularioApoderado extends StatefulWidget {
  const _FormularioApoderado({required this.api, required this.alumnoId});

  final Api api;
  final int alumnoId;

  @override
  State<_FormularioApoderado> createState() => _FormularioApoderadoState();
}

class _FormularioApoderadoState extends State<_FormularioApoderado> {
  final _nombres = TextEditingController();
  final _telefono = TextEditingController();
  String _parentesco = 'madre';
  bool _enviando = false;
  Map<String, List<String>> _errores = const {};

  @override
  void dispose() {
    _nombres.dispose();
    _telefono.dispose();
    super.dispose();
  }

  Future<void> _guardar() async {
    setState(() {
      _enviando = true;
      _errores = const {};
    });
    try {
      final datos = await widget.api.post('admin/alumnos/${widget.alumnoId}/apoderados', {
        'nombres': _nombres.text.trim(),
        'telefono': _telefono.text.trim(),
        'parentesco': _parentesco,
      }) as Map<String, dynamic>;
      if (!mounted) return;
      final nueva = datos['cuenta_nueva'] == true;
      mostrarExito(
        context,
        nueva ? 'Listo. Entra a la app con su celular y la contraseña inicial.' : 'Listo. Se agregó a su cuenta existente.',
      );
      Navigator.of(context).pop(true);
    } on ErrorApi catch (error) {
      if (!mounted) return;
      setState(() => _errores = error.campos);
      if (error.campos.isEmpty) mostrarError(context, error);
    } finally {
      if (mounted) setState(() => _enviando = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      // El formulario sube con el teclado.
      padding: EdgeInsets.fromLTRB(16, 0, 16, 16 + MediaQuery.viewInsetsOf(context).bottom),
      child: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            const Text('Agregar padre, madre o apoderado', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
            const SizedBox(height: 12),
            SegmentedButton<String>(
              segments: const [
                ButtonSegment(value: 'madre', label: Text('Madre')),
                ButtonSegment(value: 'padre', label: Text('Padre')),
                ButtonSegment(value: 'apoderado', label: Text('Apoderado')),
              ],
              selected: {_parentesco},
              onSelectionChanged: (valor) => setState(() => _parentesco = valor.first),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _telefono,
              keyboardType: TextInputType.phone,
              inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'[0-9+ \-]'))],
              decoration: InputDecoration(labelText: 'Celular (su usuario en la app)', errorText: _errores['telefono']?.first),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _nombres,
              textCapitalization: TextCapitalization.words,
              decoration: InputDecoration(
                labelText: 'Nombres y apellidos',
                helperText: 'Si el celular ya está registrado (un hermano), puedes dejarlo vacío.',
                errorText: _errores['nombres']?.first,
              ),
            ),
            if (_errores['parentesco'] != null)
              Padding(
                padding: const EdgeInsets.only(top: 8),
                child: Text(_errores['parentesco']!.first, style: const TextStyle(color: Marca.primario)),
              ),
            const SizedBox(height: 16),
            FilledButton(onPressed: _enviando ? null : _guardar, child: Text(_enviando ? 'Guardando…' : 'Guardar')),
          ],
        ),
      ),
    );
  }
}

/// Un permiso para hoy: salida anticipada, ingreso tarde o inasistencia
/// justificada. El servidor avisa a sus apoderados.
class _FormularioPermiso extends StatefulWidget {
  const _FormularioPermiso({required this.api, required this.alumnoId});

  final Api api;
  final int alumnoId;

  @override
  State<_FormularioPermiso> createState() => _FormularioPermisoState();
}

class _FormularioPermisoState extends State<_FormularioPermiso> {
  final _motivo = TextEditingController();
  String _tipo = 'salida_anticipada';
  TimeOfDay _hora = TimeOfDay.now();
  bool _enviando = false;
  Map<String, List<String>> _errores = const {};

  bool get _llevaHora => _tipo != 'inasistencia';

  @override
  void dispose() {
    _motivo.dispose();
    super.dispose();
  }

  String _dos(int n) => n.toString().padLeft(2, '0');

  Future<void> _elegirHora() async {
    final hora = await showTimePicker(context: context, initialTime: _hora);
    if (hora != null) setState(() => _hora = hora);
  }

  Future<void> _guardar() async {
    final hoy = DateTime.now();
    setState(() {
      _enviando = true;
      _errores = const {};
    });
    try {
      await widget.api.post('admin/permisos', {
        'alumno_id': widget.alumnoId,
        'tipo': _tipo,
        'fecha': '${hoy.year}-${_dos(hoy.month)}-${_dos(hoy.day)}',
        if (_llevaHora) 'hora': '${_dos(_hora.hour)}:${_dos(_hora.minute)}',
        'motivo': _motivo.text.trim(),
      });
      if (mounted) Navigator.of(context).pop(true);
    } on ErrorApi catch (error) {
      if (!mounted) return;
      setState(() => _errores = error.campos);
      if (error.campos.isEmpty) mostrarError(context, error);
    } finally {
      if (mounted) setState(() => _enviando = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.fromLTRB(16, 0, 16, 16 + MediaQuery.viewInsetsOf(context).bottom),
      child: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            const Text('Dar permiso para hoy', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
            const SizedBox(height: 12),
            DropdownButtonFormField<String>(
              // Ocupa el ancho disponible: en pantallas angostas el texto se recorta en vez de desbordarse.
              isExpanded: true,
              initialValue: _tipo,
              decoration: const InputDecoration(labelText: 'Tipo de permiso'),
              items: const [
                DropdownMenuItem(value: 'salida_anticipada', child: Text('Salida anticipada')),
                DropdownMenuItem(value: 'ingreso_tarde', child: Text('Ingreso tarde')),
                DropdownMenuItem(value: 'inasistencia', child: Text('Inasistencia justificada')),
              ],
              onChanged: (valor) => setState(() => _tipo = valor ?? _tipo),
            ),
            if (_llevaHora) ...[
              const SizedBox(height: 12),
              OutlinedButton.icon(
                style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(48)),
                onPressed: _elegirHora,
                icon: const Icon(Icons.schedule),
                label: Text('Hora: ${_dos(_hora.hour)}:${_dos(_hora.minute)}'),
              ),
              if (_errores['hora'] != null) Text(_errores['hora']!.first, style: const TextStyle(color: Marca.primario)),
            ],
            const SizedBox(height: 12),
            TextField(
              controller: _motivo,
              maxLength: 255,
              decoration: InputDecoration(labelText: 'Motivo', errorText: _errores['motivo']?.first),
            ),
            const SizedBox(height: 8),
            FilledButton(onPressed: _enviando ? null : _guardar, child: Text(_enviando ? 'Registrando…' : 'Registrar y avisar')),
          ],
        ),
      ),
    );
  }
}
