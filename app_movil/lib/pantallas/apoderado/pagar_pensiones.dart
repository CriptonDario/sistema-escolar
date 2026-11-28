import 'dart:async';

import 'package:material_ui/material_ui.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../componentes/carga.dart';
import '../../nucleo/api.dart';
import '../../nucleo/tema.dart';

/// Abre la página de pago de la pasarela en el navegador. Se puede reemplazar
/// en las pruebas para no abrir nada.
Future<bool> Function(Uri) abrirPasarelaDePago = (direccion) => launchUrl(direccion, mode: LaunchMode.externalApplication);

/// Cada cuánto la pantalla de espera pregunta si el pago ya llegó.
Duration intervaloDeConsultaDePago = const Duration(seconds: 3);

/// Pagar pensiones en línea: se marcan los meses pendientes (los vencidos ya
/// vienen marcados), se paga en la pasarela y la app espera la confirmación.
class PagarPensiones extends StatefulWidget {
  const PagarPensiones({
    super.key,
    required this.api,
    required this.prefijo,
    required this.pensiones,
    required this.montoPorMes,
    required this.alPagar,
  });

  final Api api;

  /// "hijos/3": el alumno cuyas pensiones se pagan.
  final String prefijo;
  final List<Map<String, dynamic>> pensiones;
  final double montoPorMes;

  /// Se llama cuando el pago quedó confirmado, para recargar el estado de cuenta.
  final Future<void> Function() alPagar;

  @override
  State<PagarPensiones> createState() => _PagarPensionesState();
}

class _PagarPensionesState extends State<PagarPensiones> {
  late final Set<int> _elegidos = {
    for (final p in widget.pensiones)
      if (p['estado'] == 'vencida') p['mes'] as int,
  };
  bool _enviando = false;

  List<Map<String, dynamic>> get _porPagar => widget.pensiones.where((p) => p['estado'] != 'pagada').toList();

  /// Nunca queda marcado un mes que ya no está por pagar.
  @override
  void didUpdateWidget(PagarPensiones anterior) {
    super.didUpdateWidget(anterior);
    final porPagar = {for (final p in _porPagar) p['mes'] as int};
    _elegidos.removeWhere((mes) => !porPagar.contains(mes));
  }

  Future<void> _pagar() async {
    setState(() => _enviando = true);
    try {
      final cobro =
          await widget.api.post('${widget.prefijo}/pensiones/pagar', {'meses': (_elegidos.toList()..sort())}) as Map<String, dynamic>;
      final abierto = await abrirPasarelaDePago(Uri.parse(cobro['url'] as String));
      if (!mounted) return;
      if (!abierto) {
        mostrarError(context, ErrorApi('No se pudo abrir la página de pago. Inténtalo de nuevo.'));
        return;
      }
      final pagado = await Navigator.of(context).push<bool>(
        MaterialPageRoute(
          builder: (_) =>
              PantallaEsperandoPago(api: widget.api, referencia: cobro['referencia'] as String, detalle: cobro['detalle'] as String),
        ),
      );
      if (pagado == true) await widget.alPagar();
    } on Object catch (error) {
      if (mounted) mostrarError(context, error);
    } finally {
      if (mounted) setState(() => _enviando = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final total = widget.montoPorMes * _elegidos.length;

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            const Text('Pagar en línea', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
            const SizedBox(height: 4),
            Text(
              'Marca los meses que quieres pagar · S/ ${widget.montoPorMes.toStringAsFixed(2)} por mes',
              style: const TextStyle(color: Marca.textoSuave),
            ),
            const SizedBox(height: 12),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                for (final p in _porPagar)
                  FilterChip(
                    label: Text(p['estado'] == 'vencida' ? '${p['nombre']} (vencida)' : p['nombre'] as String),
                    selected: _elegidos.contains(p['mes']),
                    selectedColor: const Color(0x26FD0D0D),
                    onSelected: _enviando
                        ? null
                        : (marcado) => setState(() => marcado ? _elegidos.add(p['mes'] as int) : _elegidos.remove(p['mes'])),
                  ),
              ],
            ),
            const SizedBox(height: 16),
            FilledButton.icon(
              onPressed: _elegidos.isEmpty || _enviando ? null : _pagar,
              icon: const Icon(Icons.credit_card),
              label: Text(
                _enviando
                    ? 'Abriendo el pago…'
                    : _elegidos.isEmpty
                    ? 'Marca al menos un mes'
                    : 'Pagar S/ ${total.toStringAsFixed(2)}',
              ),
            ),
            const SizedBox(height: 8),
            const Text(
              'Con tarjeta, Yape u otros medios en Mercado Pago. El pago se confirma al instante y te llega un mensaje con el recibo.',
              style: TextStyle(color: Marca.textoSuave, fontSize: 12),
            ),
          ],
        ),
      ),
    );
  }
}

/// Mientras el apoderado paga en el navegador: pregunta al colegio cada pocos
/// segundos (y apenas vuelve a la app) si el pago llegó, y lo muestra al instante.
class PantallaEsperandoPago extends StatefulWidget {
  const PantallaEsperandoPago({super.key, required this.api, required this.referencia, required this.detalle});

  final Api api;
  final String referencia;
  final String detalle;

  @override
  State<PantallaEsperandoPago> createState() => _PantallaEsperandoPagoState();
}

class _PantallaEsperandoPagoState extends State<PantallaEsperandoPago> with WidgetsBindingObserver {
  /// Pasado este tiempo deja de preguntar sola; el apoderado puede volver a intentarlo.
  static const _tiempoMaximo = Duration(minutes: 10);

  Timer? _reloj;
  DateTime _inicio = DateTime.now();
  Map<String, dynamic>? _confirmado;
  bool _preguntando = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _empezar();
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _reloj?.cancel();
    super.dispose();
  }

  /// Al volver del navegador se pregunta en ese mismo momento.
  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed && _confirmado == null) _consultar();
  }

  void _empezar() {
    _reloj?.cancel();
    _inicio = DateTime.now();
    _reloj = Timer.periodic(intervaloDeConsultaDePago, (_) {
      if (DateTime.now().difference(_inicio) > _tiempoMaximo) {
        _reloj?.cancel();
        if (mounted) setState(() {});
        return;
      }
      _consultar();
    });
  }

  Future<void> _consultar() async {
    if (_preguntando || _confirmado != null) return;
    _preguntando = true;
    try {
      final estado = await widget.api.get('pagos-en-linea/${widget.referencia}') as Map<String, dynamic>;
      if (!mounted) return;
      if (estado['pagado'] == true) {
        _reloj?.cancel();
        setState(() => _confirmado = estado);
      }
    } on Object {
      // Sin red por un momento: se vuelve a preguntar en la siguiente vuelta.
    } finally {
      _preguntando = false;
    }
  }

  @override
  Widget build(BuildContext context) {
    final confirmado = _confirmado;
    final sigueEsperando = _reloj?.isActive ?? false;

    return PopScope(
      canPop: true,
      onPopInvokedWithResult: (_, _) => _reloj?.cancel(),
      child: Scaffold(
        appBar: AppBar(title: const Text('Pago en línea')),
        body: ListView(
          padding: const EdgeInsets.all(24),
          children: [
            const SizedBox(height: 24),
            if (confirmado != null) ...[
              const Icon(Icons.verified, color: Marca.exito, size: 80),
              const SizedBox(height: 16),
              const Text(
                '¡Pago recibido!',
                textAlign: TextAlign.center,
                style: TextStyle(fontSize: 24, fontWeight: FontWeight.w800),
              ),
              const SizedBox(height: 8),
              Text('${confirmado['detalle']} · S/ ${(confirmado['monto'] as num).toStringAsFixed(2)}', textAlign: TextAlign.center),
              if ((confirmado['recibos'] as List).isNotEmpty) ...[
                const SizedBox(height: 4),
                Text(
                  'Recibo N.° ${(confirmado['recibos'] as List).join(', ')}',
                  textAlign: TextAlign.center,
                  style: const TextStyle(color: Marca.textoSuave),
                ),
              ],
              const SizedBox(height: 24),
              FilledButton(onPressed: () => Navigator.of(context).pop(true), child: const Text('Listo')),
            ] else ...[
              if (sigueEsperando)
                const Center(child: CircularProgressIndicator())
              else
                const Icon(Icons.hourglass_empty, size: 64, color: Marca.textoSuave),
              const SizedBox(height: 20),
              Text(
                sigueEsperando ? 'Esperando la confirmación del pago…' : 'Todavía no vemos el pago',
                textAlign: TextAlign.center,
                style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800),
              ),
              const SizedBox(height: 8),
              Text(
                sigueEsperando
                    ? '${widget.detalle}.\nTermina el pago en el navegador y vuelve aquí: se confirma solo en unos segundos.'
                    : 'Si pagaste, te llegará un mensaje en cuanto se confirme. Si no, puedes intentarlo de nuevo o pagar en secretaría.',
                textAlign: TextAlign.center,
                style: const TextStyle(color: Marca.textoSuave),
              ),
              const SizedBox(height: 24),
              if (!sigueEsperando)
                FilledButton.tonal(
                  onPressed: () {
                    setState(_empezar);
                    _consultar();
                  },
                  child: const Text('Volver a revisar'),
                ),
              TextButton(onPressed: () => Navigator.of(context).pop(false), child: const Text('Cerrar')),
            ],
          ],
        ),
      ),
    );
  }
}
