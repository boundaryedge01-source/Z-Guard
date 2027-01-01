/// Konfigurasi build per perusahaan (white label). Biasanya diisi oleh `tool/build_tenant.dart`
/// dari `tenants/<kode>/tenant.json`, atau manual, misalnya:
/// `flutter build apk --dart-define=API_URL=https://acme.altera.id/api/v1 --dart-define=APP_NAME="Acme Guard"`
class AppConfig {
  const AppConfig._();

  /// Default untuk emulator Android yang mengakses `php artisan serve` di komputer
  /// (tenant demo: `demo.localhost`, lihat README backend).
  static const String apiUrl = String.fromEnvironment('API_URL', defaultValue: 'http://10.0.2.2:8000/api/v1');

  static const String appName = String.fromEnvironment('APP_NAME', defaultValue: 'ALTERA');

  static const String companyName = String.fromEnvironment('COMPANY_NAME', defaultValue: 'PT. Zeta Karya CIGS');

  /// Warna utama dalam format hex `#RRGGBB`.
  static const String primaryColor = String.fromEnvironment('PRIMARY_COLOR', defaultValue: '#1F3A5F');

  /// applicationId Android; juga menjadi alamat balik login Google (lihat AndroidManifest, CallbackActivity).
  static const String applicationId = String.fromEnvironment('APP_ID', defaultValue: 'id.co.altera.app');

  /// Skema tautan balik login Google: applicationId huruf kecil, garis bawah diganti tanda hubung
  /// (skema URL tidak boleh memuat garis bawah). Harus sama dengan `authScheme` di build.gradle.kts.
  static String get authScheme => applicationId.toLowerCase().replaceAll('_', '-');

  /// Alamat web server perusahaan (tanpa /api/v1), untuk halaman yang dibuka di browser.
  static String get webUrl => Uri.parse(apiUrl).origin;
}

/// Firebase untuk notifikasi dari server (laporan, perintah, persetujuan). Diisi `tool/build_tenant.dart`
/// dari `tenants/<kode>/google-services.json` bila ada; tanpa itu aplikasi tetap jalan, hanya tanpa push.
class FirebaseConfig {
  const FirebaseConfig._();

  static const String apiKey = String.fromEnvironment('FIREBASE_API_KEY');
  static const String appId = String.fromEnvironment('FIREBASE_APP_ID');
  static const String senderId = String.fromEnvironment('FIREBASE_SENDER_ID');
  static const String projectId = String.fromEnvironment('FIREBASE_PROJECT_ID');

  static bool get isConfigured => apiKey != '' && appId != '' && senderId != '' && projectId != '';
}
