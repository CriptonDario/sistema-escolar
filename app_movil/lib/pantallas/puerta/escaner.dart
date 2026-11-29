import 'package:material_ui/material_ui.dart';
import 'package:mobile_scanner/mobile_scanner.dart';

import '../../componentes/apoderados.dart';
import '../../nucleo/api.dart';
import '../../nucleo/avisos.dart';
import '../../nucleo/cola_marcas.dart';
import '../../nucleo/tema.dart';

/// Registro de asistencia en la puerta: la cámara lee el QR del carné, o se
/// escribe el código a mano. Sirve para alumnos y para personal.
///
/// De arriba abajo: el resultado de la última marca (con la foto, para
/// comparar la cara), las marcas guardadas sin internet si las hay, la
/// cámara, y el campo del código, que queda siempre a la vista.
class PantallaEscaner extends StatefulWidget {
  const PantallaEscaner({super.key, required this.api, required this.cola, this.conCamara = true});

  final Api api;

  /// Donde quedan las marcas cuando no hay internet.
  final ColaDeMarcas cola;

  /// Falso en las pruebas y donde no hay cámara: queda solo el campo de texto.
  final bool conCamara;

  @override
  State<PantallaEscaner> createState() => PantallaEscanerState();
}

class PantallaEscanerState extends State<PantallaEscaner> {
  final _codigo = TextEditingController();
  // Sin cámara (pruebas) tampoco suena: no hay audio ni vibrador ahí.
  late final _avisos = AvisosDePuerta(activo: widget.conCamara);
  late final MobileScannerController? _camara = widget.conCamara ? MobileScannerController(formats: const [BarcodeFormat.qrCode]) : null;
  bool _linterna = false;
  Map<String, dynamic>? _resultado;
  String? _error;
  bool _enVuelo = false;
  String _ultimoCodigo = '';
  DateTime _ultimoMomento = DateTime.fromMillisecondsSinceEpoch(0);

  @override
  void initState() {
    super.initState();
    widget.cola.activar();
    widget.cola.addListener(_alCambiarLaCola);
  }

  /// Cuando lo guardado sin internet ya se envió, el aviso deja de decir que falta.
  void _alCambiarLaCola() {
    if (!mounted || _resultado?['evento'] != 'sin_conexion' || widget.cola.pendientes.isNotEmpty || widget.cola.enviando) return;
    setState(() => _resultado = null);
  }

  @override
  void dispose() {
    widget.cola.removeListener(_alCambiarLaCola);
    _codigo.dispose();
    _camara?.dispose();
    _avisos.cerrar();
    super.dispose();
  }

  /// La cámara lee el mismo QR muchas veces por segundo: se ignora el mismo
  /// código durante unos segundos y nunca hay dos envíos a la vez.
  Future<void> marcar(String codigo, {bool aMano = false}) async {
    final limpio = codigo.trim();
    final ahora = DateTime.now();
    final repetido = limpio == _ultimoCodigo && ahora.difference(_ultimoMomento) < const Duration(seconds: 4);
    if (limpio.isEmpty || _enVuelo || (repetido && !aMano)) return;

    _enVuelo = true;
    _ultimoCodigo = limpio;
    _ultimoMomento = ahora;

    try {
      final datos = await widget.api.post('asistencia/marcar', {'codigo': limpio}) as Map<String, dynamic>;
      _avisos.avisar(ResultadoMarca.desdeEvento(datos['evento'] as String?));
      _mostrar(datos);
      // Hay internet: si quedaba algo guardado, que salga ya.
      if (widget.cola.pendientes.isNotEmpty) widget.cola.enviar();
    } on ErrorApi catch (error) {
      if (error.estado == 0) {
        // Sin internet: se guarda y se envía sola al volver la conexión.
        await widget.cola.agregar(limpio);
        _avisos.avisar(ResultadoMarca.guardada);
        _mostrar({'evento': 'sin_conexion', 'mensaje': 'Guardada sin internet', 'codigo': limpio});
      } else {
        _avisos.avisar(ResultadoMarca.error);
        if (mounted) {
          setState(() {
            _resultado = null;
            _error = error.mensaje;
          });
        }
      }
    } finally {
      _enVuelo = false;
    }
  }

  void _mostrar(Map<String, dynamic> datos) {
    if (!mounted) return;
    setState(() {
      _resultado = datos;
      _error = null;
    });
  }

  void _enviarAMano() {
    // Con un envío en camino, lo escrito se conserva para el siguiente toque.
    if (_enVuelo) return;
    marcar(_codigo.text, aMano: true);
    _codigo.clear();
  }

  Future<void> _alternarLinterna() async {
    await _camara?.toggleTorch();
    if (mounted) setState(() => _linterna = !_linterna);
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
          child: _Resultado(resultado: _resultado, error: _error, cabeceras: {if (widget.api.token != null) 'Authorization': 'Bearer ${widget.api.token}'}),
        ),
        // Al marcar a un alumno, la puerta ve quién puede recogerlo.
        if (_error == null && (_resultado?['persona'] as Map<String, dynamic>?)?['tipo'] == 'alumno')
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
            child: QuienLoRecoge(apoderados: apoderadosDe(_resultado!['persona'] as Map<String, dynamic>)),
          ),
        ListenableBuilder(
          listenable: widget.cola,
          builder: (context, _) => _EstadoDeLaCola(cola: widget.cola),
        ),
        Expanded(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: _camara == null
                ? const _SinCamara()
                : _Camara(controlador: _camara, linterna: _linterna, alternarLinterna: _alternarLinterna, alLeer: marcar),
          ),
        ),
        SafeArea(
          top: false,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
            child: Row(
              children: [
                Expanded(
                  child: TextField(
                    controller: _codigo,
                    decoration: const InputDecoration(labelText: 'Código del carné', prefixIcon: Icon(Icons.keyboard)),
                    textCapitalization: TextCapitalization.characters,
                    textInputAction: TextInputAction.done,
                    autocorrect: false,
                    onSubmitted: (_) => _enviarAMano(),
                  ),
                ),
                const SizedBox(width: 10),
                SizedBox(
                  width: 110,
                  child: FilledButton(onPressed: _enviarAMano, child: const Text('Marcar')),
                ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}

/// La cámara con un marco guía y el botón de la linterna.
class _Camara extends StatelessWidget {
  const _Camara({required this.controlador, required this.linterna, required this.alternarLinterna, required this.alLeer});

  final MobileScannerController controlador;
  final bool linterna;
  final VoidCallback alternarLinterna;
  final void Function(String codigo) alLeer;

  @override
  Widget build(BuildContext context) {
    return ClipRRect(
      borderRadius: BorderRadius.circular(20),
      child: Stack(
        fit: StackFit.expand,
        children: [
          ColoredBox(
            color: Colors.black,
            child: MobileScanner(
              controller: controlador,
              errorBuilder: (context, error) => const _CamaraConFalla(),
              onDetect: (captura) {
                final valor = captura.barcodes.isEmpty ? null : captura.barcodes.first.rawValue;
                if (valor != null) alLeer(valor);
              },
            ),
          ),
          // Marco guía: dónde poner el carné.
          Center(
            child: FractionallySizedBox(
              widthFactor: 0.62,
              child: AspectRatio(
                aspectRatio: 1,
                // Borde blanco con un filo oscuro alrededor: se ve sobre fondos claros y oscuros.
                child: DecoratedBox(
                  decoration: BoxDecoration(
                    border: Border.all(color: const Color(0x73000000), width: 1.5),
                    borderRadius: BorderRadius.circular(20),
                  ),
                  child: Padding(
                    padding: const EdgeInsets.all(1.5),
                    child: DecoratedBox(
                      decoration: BoxDecoration(
                        border: Border.all(color: Colors.white.withValues(alpha: 0.95), width: 3),
                        borderRadius: BorderRadius.circular(18),
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ),
          const Positioned(
            left: 0,
            right: 0,
            bottom: 14,
            child: Text(
              'Acerca el QR del carné al recuadro',
              textAlign: TextAlign.center,
              style: TextStyle(color: Colors.white, fontWeight: FontWeight.w600, shadows: [Shadow(blurRadius: 6)]),
            ),
          ),
          Positioned(
            top: 10,
            right: 10,
            child: IconButton.filled(
              tooltip: linterna ? 'Apagar linterna' : 'Encender linterna',
              style: IconButton.styleFrom(backgroundColor: Colors.black54, foregroundColor: Colors.white),
              onPressed: alternarLinterna,
              icon: Icon(linterna ? Icons.flashlight_off : Icons.flashlight_on),
            ),
          ),
        ],
      ),
    );
  }
}

class _SinCamara extends StatelessWidget {
  const _SinCamara();

  @override
  Widget build(BuildContext context) {
    return const Center(
      child: Text('Escribe el código del carné abajo.', style: TextStyle(color: Marca.textoSuave)),
    );
  }
}

/// Cuando no hay cámara o no se dio permiso: se puede seguir marcando a mano.
class _CamaraConFalla extends StatelessWidget {
  const _CamaraConFalla();

  @override
  Widget build(BuildContext context) {
    return const ColoredBox(
      color: Colors.black,
      child: Align(
        alignment: Alignment(0, -0.85),
        child: Padding(
          padding: EdgeInsets.symmetric(horizontal: 56),
          child: Text(
            'No se pudo abrir la cámara. Revisa el permiso o escribe el código abajo.',
            textAlign: TextAlign.center,
            style: TextStyle(color: Colors.white, fontSize: 15, fontWeight: FontWeight.w600),
          ),
        ),
      ),
    );
  }
}

/// Aviso de marcas guardadas sin internet (y de las que el servidor rechazó).
class _EstadoDeLaCola extends StatelessWidget {
  const _EstadoDeLaCola({required this.cola});

  final ColaDeMarcas cola;

  @override
  Widget build(BuildContext context) {
    final pendientes = cola.pendientes.length;
    final rechazadas = cola.rechazadas;
    if (pendientes == 0 && rechazadas.isEmpty) return const SizedBox.shrink();

    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 10, 16, 0),
      child: Column(
        children: [
          if (pendientes > 0)
            _Franja(
              color: Marca.sinConexion,
              icono: Icons.cloud_upload_outlined,
              texto: pendientes == 1 ? '1 marca guardada sin internet' : '$pendientes marcas guardadas sin internet',
              detalle: 'Se enviarán solas al volver la conexión.',
              accion: cola.enviando
                  ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white))
                  : TextButton(
                      onPressed: cola.enviar,
                      style: TextButton.styleFrom(foregroundColor: Colors.white),
                      child: const Text('Enviar ya'),
                    ),
            ),
          if (rechazadas.isNotEmpty) ...[
            if (pendientes > 0) const SizedBox(height: 8),
            _Franja(
              color: Marca.errorFondo,
              icono: Icons.report_outlined,
              texto: rechazadas.length == 1 ? '1 marca no se pudo registrar' : '${rechazadas.length} marcas no se pudieron registrar',
              detalle: 'Toca "Ver" para revisarlas.',
              accion: TextButton(
                onPressed: () => _verRechazadas(context),
                style: TextButton.styleFrom(foregroundColor: Colors.white),
                child: const Text('Ver'),
              ),
            ),
          ],
        ],
      ),
    );
  }

  Future<void> _verRechazadas(BuildContext context) async {
    await showDialog<void>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Marcas no registradas'),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              for (final marca in cola.rechazadas)
                Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: Text.rich(
                    TextSpan(
                      children: [
                        TextSpan(
                          text: '${marca.codigo}\n',
                          style: const TextStyle(fontWeight: FontWeight.w700),
                        ),
                        TextSpan(
                          text: marca.motivo,
                          style: const TextStyle(color: Marca.textoSuave),
                        ),
                      ],
                    ),
                  ),
                ),
              const Text('Si hace falta, márcalas a mano desde "Buscar" o avisa en secretaría.'),
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: () {
              cola.olvidarRechazadas();
              Navigator.of(context).pop();
            },
            child: const Text('Entendido'),
          ),
        ],
      ),
    );
  }
}

class _Franja extends StatelessWidget {
  const _Franja({required this.color, required this.icono, required this.texto, required this.detalle, required this.accion});

  final Color color;
  final IconData icono;
  final String texto;
  final String detalle;
  final Widget accion;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.fromLTRB(14, 10, 8, 10),
      decoration: BoxDecoration(color: color, borderRadius: BorderRadius.circular(14)),
      child: Row(
        children: [
          Icon(icono, color: Colors.white),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  texto,
                  style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700),
                ),
                Text(detalle, style: const TextStyle(color: Color(0xD9FFFFFF), fontSize: 12.5)),
              ],
            ),
          ),
          accion,
        ],
      ),
    );
  }
}

/// El resultado de la última marca: color según qué pasó, y la foto (o las
/// iniciales) de la persona para comparar con quien trae el carné.
class _Resultado extends StatelessWidget {
  const _Resultado({required this.resultado, required this.error, this.cabeceras = const {}});

  final Map<String, dynamic>? resultado;
  final String? error;

  /// Para pedir la foto, que está protegida (lleva el token de la sesión).
  final Map<String, String> cabeceras;

  @override
  Widget build(BuildContext context) {
    final (Color color, IconData icono, String titulo, String detalle) = _contenido();
    final persona = error == null ? (resultado?['persona'] as Map<String, dynamic>?) : null;
    final esPersona = persona != null && persona['tipo'] != 'visitante';

    return Semantics(
      liveRegion: true,
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 220),
        constraints: const BoxConstraints(minHeight: 132),
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(color: color, borderRadius: BorderRadius.circular(20)),
        child: Row(
          children: [
            if (esPersona)
              _FotoDePersona(nombre: persona['nombre'] as String? ?? '', foto: persona['foto'] as String?, cabeceras: cabeceras)
            else
              Container(
                width: 84,
                height: 104,
                decoration: BoxDecoration(color: const Color(0x26FFFFFF), borderRadius: BorderRadius.circular(14)),
                child: Icon(icono, color: error != null ? Marca.errorAcento : Colors.white, size: 42),
              ),
            const SizedBox(width: 14),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    titulo,
                    style: const TextStyle(color: Colors.white, fontSize: 19, fontWeight: FontWeight.w800, height: 1.2),
                  ),
                  if (detalle.isNotEmpty) ...[const SizedBox(height: 6), Text(detalle, style: const TextStyle(color: Color(0xE6FFFFFF), fontSize: 14.5))],
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  (Color, IconData, String, String) _contenido() {
    if (error != null) {
      return (Marca.errorFondo, Icons.error_outline, error!, 'Revisa el código o márcalo desde "Buscar".');
    }
    final r = resultado;
    if (r == null) {
      return (Marca.espera, Icons.qr_code_scanner, 'Listo para marcar', 'Acerca el carné a la cámara o escribe el código.');
    }

    final evento = r['evento'] as String? ?? '';
    if (evento == 'sin_conexion') {
      return (Marca.sinConexion, Icons.cloud_off, 'Guardada sin internet', '${r['codigo']} · Se enviará sola al volver la conexión.');
    }

    final persona = r['persona'] as Map<String, dynamic>? ?? const {};
    final hora = evento == 'salida' ? 'Salida ${r['salida']}' : 'Entrada ${r['entrada']}';
    final detalle = [persona['detalle'], hora].whereType<String>().join(' · ');

    final (color, icono) = switch (evento) {
      'entrada' => (Marca.exito, Icons.check_circle_outline),
      'tardanza' => (Marca.tardeFondo, Icons.schedule),
      'salida' => (Marca.info, Icons.logout),
      _ => (Marca.neutro, Icons.info_outline),
    };
    return (color, icono, r['mensaje'] as String? ?? '', detalle);
  }
}

/// La foto de quien marcó, para comparar con la cara de quien trae el carné.
/// Sin foto (o si no carga) van sus iniciales y el aviso "Sin foto", para que
/// la pidan en secretaría.
class _FotoDePersona extends StatelessWidget {
  const _FotoDePersona({required this.nombre, required this.foto, required this.cabeceras});

  final String nombre;
  final String? foto;
  final Map<String, String> cabeceras;

  static const _ancho = 84.0;
  static const _alto = 104.0;

  @override
  Widget build(BuildContext context) {
    final sinFoto = Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        Container(
          width: _ancho,
          height: _alto - 22,
          alignment: Alignment.center,
          color: const Color(0x33FFFFFF),
          child: Text(
            _iniciales(nombre),
            style: const TextStyle(color: Colors.white, fontSize: 32, fontWeight: FontWeight.w700),
          ),
        ),
        Container(
          width: _ancho,
          height: 22,
          alignment: Alignment.center,
          color: const Color(0x55000000),
          child: const Text(
            'Sin foto',
            style: TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w600),
          ),
        ),
      ],
    );

    return Container(
      decoration: BoxDecoration(
        border: Border.all(color: Colors.white, width: 2.5),
        borderRadius: BorderRadius.circular(14),
      ),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(11.5),
        child: foto == null
            ? sinFoto
            : Image.network(
                foto!,
                headers: cabeceras,
                width: _ancho,
                height: _alto,
                fit: BoxFit.cover,
                semanticLabel: 'Foto de $nombre',
                errorBuilder: (_, _, _) => sinFoto,
              ),
      ),
    );
  }

  static String _iniciales(String nombre) {
    final partes = nombre.trim().split(RegExp(r'\s+')).where((p) => p.isNotEmpty).toList();
    if (partes.isEmpty) return '?';
    final primera = partes.first[0];
    final segunda = partes.length > 1 ? partes[1][0] : '';
    return (primera + segunda).toUpperCase();
  }
}
