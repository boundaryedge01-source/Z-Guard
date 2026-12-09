import 'package:material_ui/material_ui.dart';

import 'config.dart';
import 'models.dart';

/// Ubah `#RRGGBB` menjadi [Color]; nilai tidak valid memakai warna bawaan.
Color parseHexColor(String hex, {Color fallback = const Color(0xFF4F46E5)}) {
  final value = hex.replaceFirst('#', '');
  if (!RegExp(r'^[0-9a-fA-F]{6}$').hasMatch(value)) {
    return fallback;
  }

  return Color(int.parse('FF$value', radix: 16));
}

/// Warna & tema aplikasi: kartu putih di latar abu muda, aksen warna utama perusahaan.
class ZColors {
  const ZColors._();

  /// Warna utama perusahaan (white label), dari `--dart-define=PRIMARY_COLOR`.
  static final Color primary = parseHexColor(AppConfig.primaryColor);
  static final Color primaryDark = Color.lerp(primary, Colors.black, 0.3)!;
  static final Color primaryLight = Color.lerp(primary, Colors.white, 0.85)!;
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
    navigationBarTheme: NavigationBarThemeData(
      backgroundColor: ZColors.surface,
      indicatorColor: ZColors.primaryLight,
    ),
  );
}
