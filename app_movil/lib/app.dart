import 'package:material_ui/material_ui.dart';

import 'nucleo/api.dart';
import 'nucleo/perfil.dart';
import 'nucleo/sesion.dart';
import 'nucleo/tema.dart';
import 'pantallas/admin/alumnos.dart';
import 'pantallas/admin/inicio_admin.dart';
import 'pantallas/alumno/mas.dart';
import 'pantallas/apoderado/inicio_apoderado.dart';
import 'pantallas/apoderado/matricula.dart';
import 'pantallas/apoderado/mensajes.dart';
import 'pantallas/cambiar_clave.dart';
import 'pantallas/carne.dart';
import 'pantallas/docente/aulas.dart';
import 'pantallas/expediente/vistas.dart';
import 'pantallas/gestion.dart';
import 'pantallas/inicio.dart';
import 'pantallas/login.dart';
import 'pantallas/puerta/buscar.dart';
import 'pantallas/puerta/escaner.dart';
import 'pantallas/puerta/hoy.dart';

/// La app. Decide qué mostrar según la sesión: el login, el cambio
/// obligatorio de contraseña o las pantallas del rol.
class AppColegio extends StatelessWidget {
  const AppColegio({super.key, required this.sesion, this.conCamara = true});

  final Sesion sesion;

  /// Falso en las pruebas, donde no hay cámara.
  final bool conCamara;

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Rabí Olam',
      debugShowCheckedModeBanner: false,
      theme: temaDelColegio(),
      // Calendario, botón de volver y contadores en español, sea cual sea el idioma del teléfono.
      locale: const Locale('es'),
      supportedLocales: const [Locale('es')],
      localizationsDelegates: GlobalMaterialLocalizations.delegates,
      home: ListenableBuilder(
        listenable: sesion,
        builder: (context, _) {
          if (!sesion.lista) {
            return const Scaffold(body: Center(child: CircularProgressIndicator()));
          }
          if (!sesion.abierta) {
            return PantallaLogin(sesion: sesion);
          }
          if (sesion.perfil.debeCambiarClave) {
            return PantallaCambiarClave(sesion: sesion, obligatorio: true);
          }
          // La clave reinicia las pestañas si entra otra cuenta en el mismo teléfono.
          return PantallaInicio(
            key: ValueKey('${sesion.perfil.rol.name}-${sesion.perfil.id}'),
            sesion: sesion,
            secciones: seccionesPara(sesion, conCamara: conCamara),
          );
        },
      ),
    );
  }
}

/// Las secciones de la barra inferior para cada rol.
List<Seccion> seccionesPara(Sesion sesion, {bool conCamara = true}) {
  final Api api = sesion.api;
  final perfil = sesion.perfil;

  return switch (perfil.rol) {
    Rol.direccion => [
      Seccion(
        titulo: 'Gestión',
        icono: Icons.dashboard_outlined,
        pantalla: PantallaGestion(api: api, rol: perfil.rol),
      ),
    ],
    // El administrador: lo del colegio (resumen y alumnos) y además la puerta.
    Rol.admin => [
      Seccion(
        titulo: 'Inicio',
        icono: Icons.dashboard_outlined,
        pantalla: PantallaInicioAdmin(api: api),
      ),
      Seccion(
        titulo: 'Alumnos',
        icono: Icons.school_outlined,
        pantalla: PantallaAlumnosAdmin(api: api),
      ),
      // Todos los módulos del colegio, en un toque.
      Seccion(
        titulo: 'Gestión',
        icono: Icons.apps_outlined,
        pantalla: PantallaGestion(api: api, rol: perfil.rol),
      ),
      ...seccionesDePuerta(sesion, conCamara: conCamara),
    ],
    Rol.guardia => seccionesDePuerta(sesion, conCamara: conCamara),
    Rol.apoderado => [
      // Lo primero: cómo va el día de cada hijo. Tocar a uno abre su expediente.
      Seccion(
        titulo: 'Inicio',
        icono: Icons.home_outlined,
        pantalla: PantallaInicioApoderado(api: api, colegio: sesion.colegio, nombre: perfil.nombre),
      ),
      Seccion(
        titulo: 'Mensajes',
        icono: Icons.mark_chat_unread_outlined,
        pantalla: PantallaMensajes(api: api),
      ),
      Seccion(
        titulo: 'Matrícula',
        icono: Icons.how_to_reg,
        pantalla: PantallaMatricula(api: api),
      ),
    ],
    Rol.alumno => [
      Seccion(
        titulo: 'Mi carné',
        icono: Icons.qr_code_2,
        pantalla: PantallaCarne(sesion: sesion, codigo: perfil.codigo),
      ),
      Seccion(
        titulo: 'Notas',
        icono: Icons.grading,
        pantalla: VistaNotas(api: api, prefijo: 'mi'),
      ),
      Seccion(
        titulo: 'Tareas',
        icono: Icons.edit_note,
        pantalla: VistaTareas(api: api, prefijo: 'mi'),
      ),
      Seccion(
        titulo: 'Más',
        icono: Icons.menu,
        pantalla: PantallaMasDelAlumno(api: api),
      ),
    ],
    Rol.personal => [
      Seccion(
        titulo: 'Mis aulas',
        icono: Icons.class_outlined,
        pantalla: PantallaAulas(api: api),
      ),
      Seccion(
        titulo: 'Horario',
        icono: Icons.calendar_month,
        pantalla: VistaHorario(api: api, ruta: 'docente/horario'),
      ),
      Seccion(
        titulo: 'Asistencia',
        icono: Icons.event_available,
        pantalla: VistaAsistencia(api: api, prefijo: 'mi'),
      ),
      Seccion(
        titulo: 'Mi carné',
        icono: Icons.qr_code_2,
        pantalla: PantallaCarne(sesion: sesion, codigo: perfil.codigo),
      ),
    ],
  };
}

/// La puerta: escanear el carné, buscar a quien no lo trae y el resumen del día.
/// La usan el guardia y el administrador.
List<Seccion> seccionesDePuerta(Sesion sesion, {bool conCamara = true}) => [
  Seccion(
    titulo: 'Escanear',
    icono: Icons.qr_code_scanner,
    pantalla: PantallaEscaner(api: sesion.api, cola: sesion.colaDeMarcas, conCamara: conCamara),
    soloAlVerla: true,
  ),
  Seccion(
    titulo: 'Buscar',
    icono: Icons.person_search,
    pantalla: PantallaBuscar(api: sesion.api),
  ),
  Seccion(
    titulo: 'Hoy',
    icono: Icons.insights,
    pantalla: PantallaHoy(api: sesion.api),
  ),
];
