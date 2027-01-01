// Build APK/AAB white label untuk satu perusahaan penyewa.
//
// Pemakaian (dari folder mobile/):
//   dart run tool/build_tenant.dart <kode> [--appbundle] [--dry-run]
//
// Membaca tenants/<kode>/tenant.json, menulis android/tenant.properties sementara,
// menjalankan `flutter build`, lalu menyalin hasilnya ke build/tenants/<kode>/.
// Bila ada tenants/<kode>/google-services.json (dari Firebase console), notifikasi push ikut diaktifkan.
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

  final FirebaseDefines? firebase;
  try {
    firebase = FirebaseDefines.read(File('${tenantDir.path}/google-services.json'), config.applicationId);
  } on FormatException catch (error) {
    stderr.writeln('google-services.json: ${error.message}');
    exit(65);
  }

  final propertiesFile = File('android/tenant.properties');
  final command = [
    'build',
    appBundle ? 'appbundle' : 'apk',
    '--release',
    '--dart-define=API_URL=${config.apiUrl}',
    '--dart-define=APP_ID=${config.applicationId}',
    '--dart-define=APP_NAME=${config.appName}',
    '--dart-define=COMPANY_NAME=${config.companyName}',
    '--dart-define=PRIMARY_COLOR=${config.primaryColor}',
    ...?firebase?.arguments,
  ];

  stdout.writeln('Perusahaan : ${config.companyName} ($code)');
  stdout.writeln('Aplikasi   : ${config.appName} [${config.applicationId}]');
  stdout.writeln('Server API : ${config.apiUrl}');
  stdout.writeln('Ikon       : ${resDir.existsSync() ? resDir.path : 'bawaan ALTERA'}');
  stdout.writeln(
    'Kunci      : ${keyProperties.existsSync() ? keyProperties.path : 'kunci debug (JANGAN untuk Play Store)'}',
  );
  stdout.writeln('Notifikasi : ${firebase == null ? 'tanpa Firebase (pengingat patroli tetap jalan)' : 'Firebase ${firebase.projectId}'}');
  // Nilai Firebase tidak dicetak utuh di log build.
  stdout.writeln('Perintah   : flutter ${command.where((arg) => !arg.startsWith('--dart-define=FIREBASE_')).join(' ')}');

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
      throw FormatException('"api_url" harus URL lengkap yang berakhir /api/v1, mis. https://acme.altera.id/api/v1.');
    }

    final primaryColor = (json['primary_color'] as String?)?.trim() ?? '#1F3A5F';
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

/// Nilai Firebase untuk aplikasi Android ini, diambil dari google-services.json.
class FirebaseDefines {
  const FirebaseDefines({required this.apiKey, required this.appId, required this.senderId, required this.projectId});

  /// Null bila file tidak ada. Melempar [FormatException] bila isinya tidak cocok dengan [applicationId].
  static FirebaseDefines? read(File file, String applicationId) {
    if (!file.existsSync()) {
      return null;
    }
    final Map<String, dynamic> json;
    try {
      json = jsonDecode(file.readAsStringSync()) as Map<String, dynamic>;
    } on Object {
      throw const FormatException('bukan JSON yang valid. Unduh ulang dari Firebase console.');
    }
    final project = json['project_info'] as Map<String, dynamic>? ?? const {};
    final clients = (json['client'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
    final client = clients.where((c) {
      final info = c['client_info'] as Map<String, dynamic>? ?? const {};
      final android = info['android_client_info'] as Map<String, dynamic>? ?? const {};

      return android['package_name'] == applicationId;
    }).firstOrNull;
    if (client == null) {
      final found = clients
          .map((c) => ((c['client_info'] as Map<String, dynamic>?)?['android_client_info'] as Map<String, dynamic>?)?['package_name'])
          .whereType<String>()
          .map((name) => '"$name"')
          .join(', ');
      throw FormatException(
        'tidak ada aplikasi Android "$applicationId" di file ini (yang ada: ${found.isEmpty ? 'tidak ada' : found}). '
        'Tambahkan aplikasi Android dengan package name "$applicationId" di Firebase console, unduh ulang '
        'google-services.json, lalu perbarui secret GOOGLE_SERVICES_JSON.',
      );
    }
    final apiKeys = (client['api_key'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
    final defines = FirebaseDefines(
      apiKey: apiKeys.isEmpty ? '' : (apiKeys.first['current_key'] as String? ?? ''),
      appId: (client['client_info'] as Map<String, dynamic>)['mobilesdk_app_id'] as String? ?? '',
      senderId: project['project_number'] as String? ?? '',
      projectId: project['project_id'] as String? ?? '',
    );
    if ([defines.apiKey, defines.appId, defines.senderId, defines.projectId].any((v) => v.isEmpty)) {
      throw const FormatException('isian api_key, mobilesdk_app_id, project_number, atau project_id kosong.');
    }

    return defines;
  }

  final String apiKey;
  final String appId;
  final String senderId;
  final String projectId;

  List<String> get arguments => [
        '--dart-define=FIREBASE_API_KEY=$apiKey',
        '--dart-define=FIREBASE_APP_ID=$appId',
        '--dart-define=FIREBASE_SENDER_ID=$senderId',
        '--dart-define=FIREBASE_PROJECT_ID=$projectId',
      ];
}
