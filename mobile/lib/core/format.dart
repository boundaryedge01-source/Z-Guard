import 'package:intl/intl.dart';

/// Format tanggal & jam dalam bahasa Indonesia.
/// Panggil `initializeDateFormatting('id_ID')` sebelum dipakai (lihat main.dart).
class Fmt {
  const Fmt._();

  static const _locale = 'id_ID';

  static String time(DateTime? value) => value == null ? '--:--' : DateFormat.Hm(_locale).format(value);

  static String dayDate(DateTime value) => DateFormat('EEEE, d MMMM y', _locale).format(value);

  static String shortDate(DateTime value) => DateFormat('d MMM y', _locale).format(value);

  static String dayShort(DateTime value) => DateFormat('EEE, d MMM', _locale).format(value);

  static String monthYear(int month, int year) => DateFormat('MMMM y', _locale).format(DateTime(year, month));

  static String apiDate(DateTime value) => DateFormat('yyyy-MM-dd').format(value);

  static String minutes(int minutes) {
    if (minutes < 60) {
      return '$minutes menit';
    }
    final hours = minutes ~/ 60;
    final rest = minutes % 60;

    return rest == 0 ? '$hours jam' : '$hours jam $rest menit';
  }

  static String distance(num meters) =>
      meters >= 1000 ? '${(meters / 1000).toStringAsFixed(1)} km' : '${meters.round()} m';
}
