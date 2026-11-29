import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

/// Identidad visual: la misma del panel web (rojo institucional, tarjetas
/// blancas redondeadas).
abstract final class Marca {
  static const primario = Color(0xFFFD0D0D);
  static const primarioOscuro = Color(0xFFCF0B0B);
  static const fondo = Color(0xFFF3F5FA);
  static const texto = Color(0xFF1C2430);
  static const textoSuave = Color(0xFF7A8394);

  static const exito = Color(0xFF16A34A);
  static const aviso = Color(0xFFE8A013);
  static const info = Color(0xFF0D6EFD);

  // Fondos de la portería: cada resultado con su color, y ninguno igual al
  // rojo del colegio (así un error no se confunde con el diseño normal).
  static const tardeFondo = Color(0xFFC2620A);
  static const neutro = Color(0xFF64748B);
  static const espera = Color(0xFF475569);
  static const errorFondo = Color(0xFF1F2937);
  static const errorAcento = Color(0xFFF87171);
  static const sinConexion = Color(0xFF4338CA);
}

ThemeData temaDelColegio() {
  final esquema = ColorScheme.fromSeed(seedColor: Marca.primario, primary: Marca.primario, surface: Colors.white);

  return ThemeData(
    colorScheme: esquema,
    scaffoldBackgroundColor: Marca.fondo,
    // Barra superior blanca: el rojo queda para lo importante (botones,
    // pestaña activa), y la app se ve más limpia y menos cansada.
    appBarTheme: const AppBarTheme(
      backgroundColor: Colors.white,
      foregroundColor: Marca.texto,
      surfaceTintColor: Colors.transparent,
      centerTitle: false,
      elevation: 0,
      scrolledUnderElevation: 1,
      shadowColor: Color(0x1A000000),
      systemOverlayStyle: SystemUiOverlayStyle(
        statusBarColor: Colors.transparent,
        statusBarIconBrightness: Brightness.dark,
        statusBarBrightness: Brightness.light,
      ),
      shape: Border(bottom: BorderSide(color: Color(0xFFE8EBF2))),
    ),
    // Avisos flotantes: no tapan la barra de pestañas.
    snackBarTheme: SnackBarThemeData(
      behavior: SnackBarBehavior.floating,
      insetPadding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
      contentTextStyle: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600, color: Colors.white),
    ),
    cardTheme: CardThemeData(
      color: Colors.white,
      elevation: 0,
      margin: EdgeInsets.zero,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(16),
        side: const BorderSide(color: Color(0xFFE8EBF2)),
      ),
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        backgroundColor: Marca.primario,
        foregroundColor: Colors.white,
        minimumSize: const Size.fromHeight(52),
        textStyle: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
      ),
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: Colors.white,
      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
      enabledBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(12),
        borderSide: const BorderSide(color: Color(0xFFD9DEE8)),
      ),
      focusedBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(12),
        borderSide: const BorderSide(color: Marca.primario, width: 2),
      ),
    ),
    navigationBarTheme: NavigationBarThemeData(
      backgroundColor: Colors.white,
      indicatorColor: Marca.primario.withValues(alpha: 0.12),
      labelTextStyle: WidgetStateProperty.all(const TextStyle(fontSize: 12, fontWeight: FontWeight.w600)),
    ),
  );
}
