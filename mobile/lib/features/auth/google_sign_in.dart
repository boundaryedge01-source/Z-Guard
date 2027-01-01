import 'dart:convert';
import 'dart:math';

import 'package:crypto/crypto.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_web_auth_2/flutter_web_auth_2.dart';

import '../../core/api_client.dart';
import '../../core/config.dart';

/// Pasangan PKCE: [challenge] dikirim lewat browser, [verifier] hanya dari aplikasi ini ke API.
class Pkce {
  const Pkce(this.verifier, this.challenge);

  factory Pkce.generate([Random? random]) {
    final source = random ?? Random.secure();
    final verifier = _base64Url(List<int>.generate(48, (_) => source.nextInt(256)));

    return Pkce(verifier, challengeOf(verifier));
  }

  static String challengeOf(String verifier) => _base64Url(sha256.convert(ascii.encode(verifier)).bytes);

  static String _base64Url(List<int> bytes) => base64Url.encode(bytes).replaceAll('=', '');

  final String verifier;
  final String challenge;
}

/// Isi tautan balik dari server setelah halaman Google.
class GoogleCallback {
  const GoogleCallback({required this.verifier, this.code, this.linkCode, this.error});

  final String verifier;
  final String? code;
  final String? linkCode;
  final String? error;
}

/// Membuka halaman login Google (lewat server perusahaan) di tab browser dan menunggu tautan balik.
class GoogleBrowserFlow {
  const GoogleBrowserFlow();

  /// Null bila pengguna menutup tab browser. [linkTicket] diisi saat menyambungkan akun dari Profil.
  Future<GoogleCallback?> start({String? linkTicket}) async {
    final pkce = Pkce.generate();
    final url = Uri.parse('${AppConfig.webUrl}/auth/google/app').replace(queryParameters: {
      'scheme': AppConfig.authScheme,
      'code_challenge': pkce.challenge,
      'link': ?linkTicket,
    });

    try {
      final result = await FlutterWebAuth2.authenticate(url: url.toString(), callbackUrlScheme: AppConfig.authScheme);
      final query = Uri.parse(result).queryParameters;
      if (query['error'] == 'cancelled') {
        return null;
      }

      return GoogleCallback(
        verifier: pkce.verifier,
        code: query['code'],
        linkCode: query['link_code'],
        error: query['error'],
      );
    } on PlatformException catch (error) {
      if (error.code == 'CANCELED') {
        return null;
      }

      throw const ApiException('Browser untuk login Google tidak bisa dibuka. Coba lagi.');
    }
  }
}

final googleBrowserFlowProvider = Provider<GoogleBrowserFlow>((ref) => const GoogleBrowserFlow());

/// Pesan untuk kode `error` dari tautan balik server.
String googleErrorMessage(String error) => switch (error) {
      'not_linked' => 'Akun Google ini belum tersambung. Masuk dengan NIP dulu, lalu hubungkan dari Profil.',
      'not_configured' => 'Login Google belum diaktifkan oleh perusahaan.',
      'inactive' => 'Akun Anda tidak aktif. Hubungi admin.',
      'linked_elsewhere' => 'Akun Google ini sudah tersambung ke akun lain.',
      'expired' || 'state' => 'Waktu login Google habis. Coba lagi.',
      _ => 'Login Google gagal. Coba lagi.',
    };
