import 'package:material_ui/material_ui.dart';

import 'models.dart';

/// Warna & tema Z-Guard: kartu putih di latar abu muda, aksen biru-ungu.
class ZColors {
  const ZColors._();

  static const primary = Color(0xFF4F46E5);
  static const primaryDark = Color(0xFF3730A3);
  static const background = Color(0xFFF4F5FA);
  static const surface = Colors.white;
  static const text = Color(0xFF1E1B4B);
  static const muted = Color(0xFF6B7280);
  static const border = Color(0xFFE5E7EB);
  static const success = Color(0xFF16A34A);
  static const warning = Color(0xFFD97706);
  static const danger = Color(0xFFDC2626);
  static const info = Color(0xFF0284C7);

  static Color forStatus(AttendanceStatus status) => switch (status) {
        AttendanceStatus.hadir => success,
        AttendanceStatus.terlambat || AttendanceStatus.alpa => danger,
        AttendanceStatus.izin || AttendanceStatus.cuti => info,
        AttendanceStatus.sakit => warning,
        AttendanceStatus.libur => muted,
      };
}

ThemeData buildTheme() {
  final scheme = ColorScheme.fromSeed(
    seedColor: ZColors.primary,
    primary: ZColors.primary,
    surface: ZColors.surface,
    error: ZColors.danger,
  );

  return ThemeData(
    colorScheme: scheme,
    scaffoldBackgroundColor: ZColors.background,
    appBarTheme: const AppBarTheme(
      backgroundColor: ZColors.background,
      foregroundColor: ZColors.text,
      elevation: 0,
      scrolledUnderElevation: 0,
      centerTitle: false,
      titleTextStyle: TextStyle(color: ZColors.text, fontSize: 18, fontWeight: FontWeight.w600),
    ),
    cardTheme: CardThemeData(
      color: ZColors.surface,
      elevation: 0,
      margin: EdgeInsets.zero,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(16),
        side: const BorderSide(color: ZColors.border),
      ),
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: ZColors.surface,
      border: OutlineInputBorder(borderRadius: BorderRadius.circular(12), borderSide: const BorderSide(color: ZColors.border)),
      enabledBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(12), borderSide: const BorderSide(color: ZColors.border)),
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        minimumSize: const Size.fromHeight(52),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
        textStyle: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600),
      ),
    ),
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(
        minimumSize: const Size.fromHeight(52),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
      ),
    ),
    navigationBarTheme: const NavigationBarThemeData(
      backgroundColor: ZColors.surface,
      indicatorColor: Color(0xFFE0E7FF),
    ),
  );
}
