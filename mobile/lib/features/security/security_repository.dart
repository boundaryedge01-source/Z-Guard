import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api_client.dart';

/// Status menu Keamanan di Profil.
class SecurityState {
  const SecurityState({
    required this.mfaEnabled,
    required this.mfaRequired,
    required this.recoveryCodesLeft,
    required this.googleAvailable,
    required this.googleLinked,
    this.googleEmail,
  });

  factory SecurityState.fromJson(Map<String, dynamic> json) => SecurityState(
        mfaEnabled: json['mfa_enabled'] == true,
        mfaRequired: json['mfa_required'] == true,
        recoveryCodesLeft: (json['recovery_codes_left'] as num?)?.toInt() ?? 0,
        googleAvailable: json['google_available'] == true,
        googleLinked: json['google_linked'] == true,
        googleEmail: json['google_email'] as String?,
      );

  final bool mfaEnabled;
  final bool mfaRequired;
  final int recoveryCodesLeft;
  final bool googleAvailable;
  final bool googleLinked;
  final String? googleEmail;
}

/// Rahasia 2FA baru yang belum aktif; [qr] berisi baris "1"/"0" untuk digambar sendiri.
class TwoFactorSetup {
  const TwoFactorSetup({required this.secret, required this.issuer, required this.qr});

  factory TwoFactorSetup.fromJson(Map<String, dynamic> json) => TwoFactorSetup(
        secret: json['secret'] as String,
        issuer: json['issuer'] as String? ?? '',
        qr: (json['qr'] as List<dynamic>? ?? const []).cast<String>(),
      );

  final String secret;
  final String issuer;
  final List<String> qr;
}

class SecurityRepository {
  SecurityRepository(this._dio);

  final Dio _dio;

  Future<SecurityState> state() => guardApi(() async {
        final response = await _dio.get<Map<String, dynamic>>('/me/security');

        return SecurityState.fromJson(response.data!);
      });

  Future<TwoFactorSetup> startTwoFactor() => guardApi(() async {
        final response = await _dio.post<Map<String, dynamic>>('/me/2fa/setup');

        return TwoFactorSetup.fromJson(response.data!);
      });

  /// Aktifkan 2FA; balas kode pemulihan yang hanya ditampilkan sekali.
  Future<List<String>> confirmTwoFactor(String code) => guardApi(() async {
        final response = await _dio.post<Map<String, dynamic>>('/me/2fa/confirm', data: {'code': code});

        return (response.data!['recovery_codes'] as List<dynamic>).cast<String>();
      });

  Future<SecurityState> disableTwoFactor(String code) => guardApi(() async {
        final response = await _dio.post<Map<String, dynamic>>('/me/2fa/disable', data: {'code': code});

        return SecurityState.fromJson(response.data!);
      });

  /// Tiket sekali pakai untuk membuka halaman sambung Google di browser.
  Future<String> googleLinkTicket() => guardApi(() async {
        final response = await _dio.post<Map<String, dynamic>>('/me/google/link');

        return response.data!['ticket'] as String;
      });

  Future<SecurityState> confirmGoogleLink(String code, String verifier) => guardApi(() async {
        final response = await _dio.post<Map<String, dynamic>>(
          '/me/google/link/confirm',
          data: {'code': code, 'code_verifier': verifier},
        );

        return SecurityState.fromJson(response.data!);
      });

  Future<SecurityState> unlinkGoogle() => guardApi(() async {
        final response = await _dio.delete<Map<String, dynamic>>('/me/google');

        return SecurityState.fromJson(response.data!);
      });
}

final securityRepositoryProvider = Provider<SecurityRepository>((ref) => SecurityRepository(ref.watch(dioProvider)));

final securityStateProvider = FutureProvider.autoDispose<SecurityState>(
  (ref) => ref.watch(securityRepositoryProvider).state(),
);
