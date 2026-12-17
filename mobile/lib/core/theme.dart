import 'package:material_ui/material_ui.dart';

import 'config.dart';
import 'models.dart';

/// Ubah `#RRGGBB` menjadi [Color]; nilai tidak valid memakai warna bawaan.
Color parseHexColor(String hex, {Color fallback = const Color(0xFF1F3A5F)}) {
  final value = hex.replaceFirst('#', '');
  if (!RegExp(r'^[0-9a-fA-F]{6}$').hasMatch(value)) {
    return fallback;
  }

  return Color(int.parse('FF$value', radix: 16));
}

/// Token tampilan aplikasi. Acuan: docs/DESIGN.md (navy tenang, satu aksen amber untuk "perlu tindakan").
class ZColors {
  const ZColors._();

  /// Warna utama perusahaan (white label), dari `--dart-define=PRIMARY_COLOR`. Bawaan: navy #1F3A5F.
  static final Color primary = parseHexColor(AppConfig.primaryColor);
  static final Color primaryDark = Color.lerp(primary, Colors.black, 0.3)!;
  static final Color primaryLight = Color.lerp(primary, Colors.white, 0.9)!;
  static const background = Color(0xFFF8FAFC);
  static const surface = Colors.white;
  static const text = Color(0xFF0F172A);
  static const muted = Color(0xFF475569);
  static const border = Color(0xFFE2E8F0);
  static const success = Color(0xFF15803D);

  /// Satu-satunya aksen: hal yang menunggu tindakan (persetujuan, pengajuan berjalan).
  static const warning = Color(0xFFB45309);
  static const danger = Color(0xFFB91C1C);
  static const info = Color(0xFF475569);

  static Color forStatus(AttendanceStatus status) => switch (status) {
        AttendanceStatus.hadir => success,
        AttendanceStatus.terlambat || AttendanceStatus.alpa => danger,
        AttendanceStatus.izin || AttendanceStatus.cuti || AttendanceStatus.sakit => info,
        AttendanceStatus.libur => muted,
      };
}

/// Sudut: kecil dan konsisten, bukan bentuk pil.
class ZRadius {
  const ZRadius._();

  static const double control = 6;
  static const double card = 8;
}

/// Huruf IBM Plex Sans (lisensi OFL, aset lokal di `assets/fonts`).
const zFontFamily = 'IBMPlexSans';

/// Angka sejajar untuk jam, nominal, dan rekap supaya mudah dibandingkan.
const zTabular = [FontFeature.tabularFigures()];

ThemeData buildTheme() {
  final scheme = ColorScheme.fromSeed(
    seedColor: ZColors.primary,
    primary: ZColors.primary,
    surface: ZColors.surface,
    error: ZColors.danger,
  ).copyWith(onSurface: ZColors.text, onSurfaceVariant: ZColors.muted, outline: ZColors.border);

  final controlShape = RoundedRectangleBorder(borderRadius: BorderRadius.circular(ZRadius.control));
  final inputBorder = OutlineInputBorder(
    borderRadius: BorderRadius.circular(ZRadius.control),
    borderSide: const BorderSide(color: Color(0xFFCBD5E1)),
  );

  return ThemeData(
    colorScheme: scheme,
    fontFamily: zFontFamily,
    scaffoldBackgroundColor: ZColors.background,
    dividerColor: ZColors.border,
    appBarTheme: const AppBarTheme(
      backgroundColor: ZColors.background,
      foregroundColor: ZColors.text,
      elevation: 0,
      scrolledUnderElevation: 0,
      centerTitle: false,
      titleTextStyle: TextStyle(fontFamily: zFontFamily, color: ZColors.text, fontSize: 18, fontWeight: FontWeight.w600),
    ),
    cardTheme: CardThemeData(
      color: ZColors.surface,
      elevation: 0,
      margin: EdgeInsets.zero,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(ZRadius.card),
        side: const BorderSide(color: ZColors.border),
      ),
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: ZColors.surface,
      border: inputBorder,
      enabledBorder: inputBorder,
      focusedBorder: inputBorder.copyWith(borderSide: BorderSide(color: ZColors.primary, width: 2)),
      labelStyle: const TextStyle(color: ZColors.muted),
      contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 14),
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        minimumSize: const Size.fromHeight(52),
        shape: controlShape,
        textStyle: const TextStyle(fontFamily: zFontFamily, fontSize: 16, fontWeight: FontWeight.w600),
      ),
    ),
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(
        minimumSize: const Size.fromHeight(52),
        shape: controlShape,
        foregroundColor: ZColors.primary,
        side: const BorderSide(color: Color(0xFFCBD5E1)),
        textStyle: const TextStyle(fontFamily: zFontFamily, fontSize: 15, fontWeight: FontWeight.w600),
      ),
    ),
    textButtonTheme: TextButtonThemeData(style: TextButton.styleFrom(shape: controlShape)),
    chipTheme: ChipThemeData(shape: controlShape, side: const BorderSide(color: ZColors.border)),
    dialogTheme: DialogThemeData(shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(ZRadius.card))),
    bottomSheetTheme: const BottomSheetThemeData(
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(ZRadius.card))),
    ),
    snackBarTheme: SnackBarThemeData(
      behavior: SnackBarBehavior.floating,
      backgroundColor: ZColors.text,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(ZRadius.control)),
    ),
    navigationBarTheme: NavigationBarThemeData(
      backgroundColor: ZColors.surface,
      indicatorColor: ZColors.primaryLight,
      indicatorShape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(ZRadius.control)),
      labelTextStyle: WidgetStateProperty.resolveWith(
        (states) => TextStyle(
          fontFamily: zFontFamily,
          fontSize: 12,
          fontWeight: states.contains(WidgetState.selected) ? FontWeight.w600 : FontWeight.w500,
          color: states.contains(WidgetState.selected) ? ZColors.primary : ZColors.muted,
        ),
      ),
    ),
  );
}
