import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../componentes/carga.dart';
import '../../componentes/tarjetas.dart';
import '../../nucleo/api.dart';
import '../../nucleo/fechas.dart';
import '../../nucleo/tema.dart';
import '../inicio.dart';
import 'hijos.dart';

/// Lo primero que ve el apoderado: cómo va el día de cada hijo (si ya entró,
/// si llegó tarde, si salió o si todavía no llega) y los últimos avisos.
/// Tocar a un hijo abre su carné, notas, horario y demás.
class PantallaInicioApoderado extends StatefulWidget {
  const PantallaInicioApoderado({super.key, required this.api, required this.colegio, required this.nombre, this.reloj});

  final Api api;
  final String colegio;

  /// Nombre del apoderado, para saludarlo.
  final String nombre;

  /// La hora actual (en las pruebas se fija).
  final DateTime Function()? reloj;

  @override
  State<PantallaInicioApoderado> createState() => _PantallaInicioApoderadoState();
}

class _PantallaInicioApoderadoState extends State<PantallaInicioApoderado> with WidgetsBindingObserver {
  /// Cada cuánto se actualiza mientras está abierta: así el "Entró a las 7:22"
  /// aparece solo, sin que el apoderado tenga que deslizar.
  static const _intervalo = Duration(seconds: 60);

  final _carga = GlobalKey<CargaState<_Datos>>();
  Timer? _temporizador;

  DateTime get _ahora => (widget.reloj ?? DateTime.now)();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _temporizador = Timer.periodic(_intervalo, (_) => _recargar());
  }

  @override
  void dispose() {
    _temporizador?.cancel();
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) _recargar();
  }

  void _recargar() => _carga.currentState?.recargar();

  Future<_Datos> _pedir() async {
    final Object? hijos;
    final Object? bandeja;
    try {
      (hijos, bandeja) = await (widget.api.get('hijos'), widget.api.get('mensajes', consulta: {'limite': '3'})).wait;
    } on ParallelWaitError<(Object?, Object?), (AsyncError?, AsyncError?)> catch (e) {
      // Se muestra el motivo real ("Sin conexión con el colegio…"), no uno genérico.
      throw (e.errors.$1 ?? e.errors.$2)!.error;
    }
    final b = bandeja as Map<String, dynamic>;
    return _Datos(
      hijos: ((hijos as Map<String, dynamic>)['data'] as List).cast<Map<String, dynamic>>(),
      avisos: (b['mensajes'] as List).cast<Map<String, dynamic>>(),
      noLeidos: b['no_leidos'] as int? ?? 0,
    );
  }

  String get _saludo {
    final hora = _ahora.hour;
    final parte = hora < 12 ? 'Buenos días' : (hora < 19 ? 'Buenas tardes' : 'Buenas noches');
    final primerNombre = widget.nombre.trim().split(RegExp(r'\s+')).first;
    return primerNombre.isEmpty ? parte : '$parte, $primerNombre';
  }

  @override
  Widget build(BuildContext context) {
    return Carga<_Datos>(
      key: _carga,
      pedir: _pedir,
      construir: (context, datos, _) {
        final hoy = Fechas.larga(_ahora);
        return ListView(
          padding: const EdgeInsets.fromLTRB(16, 20, 16, 24),
          children: [
            Text(_saludo, style: const TextStyle(fontSize: 24, fontWeight: FontWeight.w800, color: Marca.texto)),
            const SizedBox(height: 2),
            Text(
              '${hoy[0].toUpperCase()}${hoy.substring(1)}',
              style: const TextStyle(color: Marca.textoSuave, fontSize: 15),
            ),
            const SizedBox(height: 18),
            if (datos.hijos.isEmpty)
              const _SinHijos()
            else
              for (final hijo in datos.hijos)
                Padding(
                  padding: const EdgeInsets.only(bottom: 12),
                  child: _TarjetaDeHijo(
                    hijo: hijo,
                    api: widget.api,
                    esFinDeSemana: _ahora.weekday >= DateTime.saturday,
                    alTocar: () => abrirExpedienteDe(context, api: widget.api, colegio: widget.colegio, hijo: hijo),
                  ),
                ),
            const SizedBox(height: 8),
            _Avisos(avisos: datos.avisos, noLeidos: datos.noLeidos, ahora: _ahora),
          ],
        );
      },
    );
  }
}

class _Datos {
  const _Datos({required this.hijos, required this.avisos, required this.noLeidos});

  final List<Map<String, dynamic>> hijos;
  final List<Map<String, dynamic>> avisos;
  final int noLeidos;
}

class _SinHijos extends StatelessWidget {
  const _SinHijos();

  @override
  Widget build(BuildContext context) {
    return const Card(
      child: Padding(
        padding: EdgeInsets.all(20),
        child: Row(
          children: [
            Icon(Icons.family_restroom, color: Marca.textoSuave, size: 32),
            SizedBox(width: 14),
            Expanded(
              child: Text(
                'Tu cuenta todavía no tiene alumnos vinculados. Avisa en secretaría.',
                style: TextStyle(color: Marca.textoSuave, fontSize: 15),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Cómo va el día de un hijo, en una línea de color.
class _EstadoDelDia {
  const _EstadoDelDia(this.icono, this.texto, this.color);

  final IconData icono;
  final String texto;
  final Color color;

  static _EstadoDelDia de(Map<String, dynamic>? hoy, {required bool esFinDeSemana}) {
    if (hoy == null) {
      return esFinDeSemana
          ? const _EstadoDelDia(Icons.weekend_outlined, 'Hoy no hay clases', Marca.textoSuave)
          : const _EstadoDelDia(Icons.hourglass_top_rounded, 'Aún no registra su entrada', Marca.textoSuave);
    }
    final entrada = hoy['entrada'];
    final salida = hoy['salida'] as String?;
    if (salida != null) {
      return _EstadoDelDia(Icons.logout_rounded, 'Salió a las $salida · Entró $entrada', Marca.info);
    }
    if (hoy['estado'] == 'tarde') {
      return _EstadoDelDia(Icons.schedule_rounded, 'Llegó tarde · Entró a las $entrada', Marca.tardeFondo);
    }
    return _EstadoDelDia(Icons.check_circle_rounded, 'Entró a las $entrada · Puntual', Marca.exito);
  }
}

class _TarjetaDeHijo extends StatelessWidget {
  const _TarjetaDeHijo({required this.hijo, required this.api, required this.esFinDeSemana, required this.alTocar});

  final Map<String, dynamic> hijo;
  final Api api;
  final bool esFinDeSemana;
  final VoidCallback alTocar;

  @override
  Widget build(BuildContext context) {
    final nombres = '${hijo['nombres']}';
    final apellidos = '${hijo['apellidos']}';
    final estado = _EstadoDelDia.de(hijo['hoy'] as Map<String, dynamic>?, esFinDeSemana: esFinDeSemana);

    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: alTocar,
        child: Column(
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 16, 12, 14),
              child: Row(
                children: [
                  _FotoRedonda(
                    foto: hijo['foto'] as String?,
                    iniciales: '${nombres.characters.firstOrNull ?? ''}${apellidos.characters.firstOrNull ?? ''}'.toUpperCase(),
                    cabeceras: api.token == null ? const {} : {'Authorization': 'Bearer ${api.token}'},
                  ),
                  const SizedBox(width: 14),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text('$nombres $apellidos', style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 18, color: Marca.texto)),
                        const SizedBox(height: 2),
                        Text((hijo['aula'] as String?) ?? 'Sin aula', style: const TextStyle(color: Marca.textoSuave)),
                        Text(switch (hijo['parentesco']) {
                          'madre' => 'Eres su madre',
                          'padre' => 'Eres su padre',
                          _ => 'Eres su apoderado',
                        }, style: const TextStyle(color: Marca.textoSuave, fontSize: 13)),
                      ],
                    ),
                  ),
                  const Icon(Icons.chevron_right_rounded, color: Marca.textoSuave),
                ],
              ),
            ),
            // El estado del día, en una franja de su color: se lee de un vistazo.
            Container(
              width: double.infinity,
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
              color: estado.color.withValues(alpha: 0.10),
              child: Row(
                children: [
                  Icon(estado.icono, color: estado.color, size: 22),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Text(
                      estado.texto,
                      style: TextStyle(color: estado.color, fontWeight: FontWeight.w700, fontSize: 15),
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _FotoRedonda extends StatelessWidget {
  const _FotoRedonda({required this.foto, required this.iniciales, required this.cabeceras});

  final String? foto;
  final String iniciales;
  final Map<String, String> cabeceras;

  static const _tamano = 56.0;

  @override
  Widget build(BuildContext context) {
    final conIniciales = Container(
      width: _tamano,
      height: _tamano,
      alignment: Alignment.center,
      decoration: BoxDecoration(color: Marca.primario.withValues(alpha: 0.10), shape: BoxShape.circle),
      child: Text(
        iniciales,
        style: const TextStyle(color: Marca.primario, fontWeight: FontWeight.w800, fontSize: 20),
      ),
    );
    if (foto == null) return conIniciales;
    return ClipOval(
      child: Image.network(
        foto!,
        headers: cabeceras,
        width: _tamano,
        height: _tamano,
        fit: BoxFit.cover,
        errorBuilder: (_, _, _) => conIniciales,
      ),
    );
  }
}

/// Los últimos avisos del colegio, con acceso a la bandeja completa.
class _Avisos extends StatelessWidget {
  const _Avisos({required this.avisos, required this.noLeidos, required this.ahora});

  final List<Map<String, dynamic>> avisos;
  final int noLeidos;
  final DateTime ahora;

  static (IconData, Color) _aspecto(String? tipo) => switch (tipo) {
    'entrada' => (Icons.login_rounded, Marca.exito),
    'tardanza' => (Icons.schedule_rounded, Marca.tardeFondo),
    'salida' => (Icons.logout_rounded, Marca.info),
    'permiso' => (Icons.assignment_turned_in_outlined, Marca.info),
    'tarea' => (Icons.edit_note_rounded, Marca.primario),
    'conducta' => (Icons.emoji_events_outlined, Marca.tardeFondo),
    'pago' => (Icons.payments_outlined, Marca.exito),
    _ => (Icons.campaign_outlined, Marca.primario),
  };

  @override
  Widget build(BuildContext context) {
    void verTodos() => PantallaInicio.irA(context, 'Mensajes');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          children: [
            const Expanded(child: TituloDeBloque('Últimos avisos')),
            if (noLeidos > 0) Etiqueta(noLeidos == 1 ? '1 sin leer' : '$noLeidos sin leer', color: Marca.primario),
            TextButton(onPressed: verTodos, child: const Text('Ver todos')),
          ],
        ),
        if (avisos.isEmpty)
          const Card(
            child: Padding(
              padding: EdgeInsets.all(18),
              child: Text(
                'Aquí aparecerán los avisos del colegio: ingresos, tareas, permisos y comunicados.',
                style: TextStyle(color: Marca.textoSuave),
              ),
            ),
          )
        else
          Card(
            clipBehavior: Clip.antiAlias,
            child: Column(
              children: [
                for (final (i, aviso) in avisos.indexed) ...[
                  if (i > 0) const Divider(height: 1, indent: 60),
                  _FilaDeAviso(aviso: aviso, aspecto: _aspecto(aviso['tipo'] as String?), ahora: ahora, alTocar: verTodos),
                ],
              ],
            ),
          ),
      ],
    );
  }
}

class _FilaDeAviso extends StatelessWidget {
  const _FilaDeAviso({required this.aviso, required this.aspecto, required this.ahora, required this.alTocar});

  final Map<String, dynamic> aviso;
  final (IconData, Color) aspecto;
  final DateTime ahora;
  final VoidCallback alTocar;

  @override
  Widget build(BuildContext context) {
    final (icono, color) = aspecto;
    final noLeido = aviso['leido'] != true;
    final fecha = aviso['fecha'] as String?;

    return InkWell(
      onTap: alTocar,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
        child: Row(
          children: [
            CircleAvatar(
              radius: 18,
              backgroundColor: color.withValues(alpha: 0.12),
              child: Icon(icono, color: color, size: 20),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    '${aviso['titulo']}',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(fontWeight: noLeido ? FontWeight.w800 : FontWeight.w600, color: Marca.texto),
                  ),
                  if (fecha != null) Text(Fechas.relativa(fecha, ahora: ahora), style: const TextStyle(color: Marca.textoSuave, fontSize: 12.5)),
                ],
              ),
            ),
            if (noLeido)
              Container(
                width: 9,
                height: 9,
                decoration: const BoxDecoration(color: Marca.primario, shape: BoxShape.circle),
              ),
          ],
        ),
      ),
    );
  }
}
