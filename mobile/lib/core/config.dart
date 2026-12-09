/// Konfigurasi build per perusahaan (white label). Biasanya diisi oleh `tool/build_tenant.dart`
/// dari `tenants/<kode>/tenant.json`, atau manual, misalnya:
/// `flutter build apk --dart-define=API_URL=https://acme.zguard.id/api/v1 --dart-define=APP_NAME="Acme Guard"`
class AppConfig {
  const AppConfig._();

  /// Default untuk emulator Android yang mengakses `php artisan serve` di komputer
  /// (tenant demo: `demo.localhost`, lihat README backend).
  static const String apiUrl = String.fromEnvironment('API_URL', defaultValue: 'http://10.0.2.2:8000/api/v1');

  static const String appName = String.fromEnvironment('APP_NAME', defaultValue: 'Z-Guard');

  static const String companyName = String.fromEnvironment('COMPANY_NAME', defaultValue: 'PT. Zeta Karya CIGS');

  /// Warna utama dalam format hex `#RRGGBB`.
  static const String primaryColor = String.fromEnvironment('PRIMARY_COLOR', defaultValue: '#4F46E5');
}
