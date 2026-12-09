// Build APK/AAB white label untuk satu perusahaan penyewa.
//
// Pemakaian (dari folder mobile/):
//   dart run tool/build_tenant.dart <kode> [--appbundle] [--dry-run]
//
// Membaca tenants/<kode>/tenant.json, menulis android/tenant.properties sementara,
// menjalankan `flutter build`, lalu menyalin hasilnya ke build/tenants/<kode>/.
import 'dart:convert';
import 'dart:io';

void main(List<String> args) async {
  final positional = args.where((arg) => !arg.startsWith('--')).toList();
  if (positional.length != 1) {
    stderr.writeln('Pemakaian: dart run tool/build_tenant.dart <kode> [--appbundle] [--dry-run]');
    exit(64);
  }

  final code = positional.single;
  final appBundle = args.contains('--appbundle');
  final dryRun = args.contains('--dry-run');
  final tenantDir = Directory('tenants/$code');
  final configFile = File('${tenantDir.path}/tenant.json');

  if (!configFile.existsSync()) {
    stderr.writeln('Tidak ada ${configFile.path}. Salin dari tenants/demo/tenant.json lalu sesuaikan.');
    exit(66);
  }

  final TenantConfig config;
  try {
    config = TenantConfig.parse(jsonDecode(configFile.readAsStringSync()) as Map<String, dynamic>);
  } on FormatException catch (error) {
    stderr.writeln('${configFile.path}: ${error.message}');
    exit(65);
  }

  final resDir = Directory('${tenantDir.path}/res');
  final keyProperties = File('${tenantDir.path}/key.properties');
  final properties = {
    'applicationId': config.applicationId,
    // Resource string Android: tanda kutip harus di-escape.
    'appName': config.appName.replaceAll("'", r"\'").replaceAll('"', r'\"'),
    if (resDir.existsSync()) 'resDir': resDir.absolute.path,
    if (keyProperties.existsSync()) 'keyProperties': keyProperties.absolute.path,
  };

  final propertiesFile = File('android/tenant.properties');
  final command = [
    'build',
    appBundle ? 'appbundle' : 'apk',
    '--release',
    '--dart-define=API_URL=${config.apiUrl}',
    '--dart-define=APP_NAME=${config.appName}',
    '--dart-define=COMPANY_NAME=${config.companyName}',
    '--dart-define=PRIMARY_COLOR=${config.primaryColor}',
  ];

  stdout.writeln('Perusahaan : ${config.companyName} ($code)');
  stdout.writeln('Aplikasi   : ${config.appName} [${config.applicationId}]');
  stdout.writeln('Server API : ${config.apiUrl}');
  stdout.writeln('Ikon       : ${resDir.existsSync() ? resDir.path : 'bawaan Z-Guard'}');
  stdout.writeln(
    'Kunci      : ${keyProperties.existsSync() ? keyProperties.path : 'kunci debug (JANGAN untuk Play Store)'}',
  );
  stdout.writeln('Perintah   : flutter ${command.join(' ')}');

  if (dryRun) {
    stdout.writeln('\nandroid/tenant.properties:');
    properties.forEach((key, value) => stdout.writeln('$key=${_escape(value)}'));
    return;
  }

  propertiesFile.writeAsStringSync(properties.entries.map((e) => '${e.key}=${_escape(e.value)}').join('\n'));

  try {
    final process = await Process.start('flutter', command, mode: ProcessStartMode.inheritStdio, runInShell: Platform.isWindows);
    final exitCode = await process.exitCode;
    if (exitCode != 0) {
      exit(exitCode);
    }
  } finally {
    propertiesFile.deleteSync();
  }

  final output = appBundle
      ? File('build/app/outputs/bundle/release/app-release.aab')
      : File('build/app/outputs/flutter-apk/app-release.apk');
  final targetDir = Directory('build/tenants/$code')..createSync(recursive: true);
  final target = output.copySync('${targetDir.path}/${config.fileSlug}${appBundle ? '.aab' : '.apk'}');

  stdout.writeln('\nSelesai: ${target.path}');
}

/// Escape nilai untuk format java.util.Properties.
String _escape(String value) => value.replaceAll(r'\', r'\\').replaceAll('\n', r'\n');

class TenantConfig {
  const TenantConfig({
    required this.companyName,
    required this.appName,
    required this.applicationId,
    required this.apiUrl,
    required this.primaryColor,
  });

  factory TenantConfig.parse(Map<String, dynamic> json) {
    String field(String key) {
      final value = json[key];
      if (value is! String || value.trim().isEmpty) {
        throw FormatException('"$key" wajib diisi.');
      }

      return value.trim();
    }

    final applicationId = field('application_id');
    if (!RegExp(r'^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$').hasMatch(applicationId)) {
      throw FormatException('"application_id" harus seperti id.co.perusahaan.app (huruf kecil, minimal dua bagian).');
    }

    final apiUrl = field('api_url');
    final uri = Uri.tryParse(apiUrl);
    if (uri == null || !uri.hasScheme || !uri.path.endsWith('/api/v1')) {
      throw FormatException('"api_url" harus URL lengkap yang berakhir /api/v1, mis. https://acme.zguard.id/api/v1.');
    }

    final primaryColor = (json['primary_color'] as String?)?.trim() ?? '#4F46E5';
    if (!RegExp(r'^#[0-9a-fA-F]{6}$').hasMatch(primaryColor)) {
      throw FormatException('"primary_color" harus format #RRGGBB.');
    }

    return TenantConfig(
      companyName: field('company_name'),
      appName: field('app_name'),
      applicationId: applicationId,
      apiUrl: apiUrl,
      primaryColor: primaryColor,
    );
  }

  final String companyName;
  final String appName;
  final String applicationId;
  final String apiUrl;
  final String primaryColor;

  String get fileSlug => appName.toLowerCase().replaceAll(RegExp(r'[^a-z0-9]+'), '-').replaceAll(RegExp(r'^-|-$'), '');
}
