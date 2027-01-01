import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'api_client.dart';

/// Identitas perusahaan dari server (`GET /branding`), dipakai di layar login.
class Branding {
  const Branding({
    required this.companyName,
    required this.brandName,
    required this.primaryColor,
    this.logoUrl,
    this.googleLogin = false,
  });

  factory Branding.fromJson(Map<String, dynamic> json) => Branding(
    companyName: json['company_name'] as String,
    brandName: json['brand_name'] as String,
    primaryColor: json['primary_color'] as String,
    logoUrl: json['logo_url'] as String?,
    googleLogin: json['google_login'] == true,
  );

  final String companyName;
  final String brandName;
  final String primaryColor;
  final String? logoUrl;

  /// Perusahaan sudah mengaktifkan "Lanjutkan dengan Google".
  final bool googleLogin;
}

/// Gagal mengambil branding (offline, server belum siap) bukan masalah: aplikasi memakai nilai build.
final brandingProvider = FutureProvider<Branding?>((ref) async {
  try {
    final response = await ref.watch(dioProvider).get<Map<String, dynamic>>('/branding');

    return Branding.fromJson(response.data!['data'] as Map<String, dynamic>);
  } catch (_) {
    return null;
  }
});
