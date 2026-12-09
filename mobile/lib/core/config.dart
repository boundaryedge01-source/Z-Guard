/// Konfigurasi build. Contoh:
/// `flutter build apk --dart-define=API_URL=https://hris.zguard.co.id/api/v1`
class AppConfig {
  const AppConfig._();

  /// Default untuk emulator Android yang mengakses `php artisan serve` di komputer.
  static const String apiUrl = String.fromEnvironment(
    'API_URL',
    defaultValue: 'http://10.0.2.2:8000/api/v1',
  );

  static const String appName = 'Z-Guard';
}
