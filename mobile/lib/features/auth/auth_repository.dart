import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api_client.dart';
import '../../core/models.dart';

/// Hasil langkah login: langsung masuk ([LoginResult]) atau masih perlu kode 2FA ([MfaChallenge]).
sealed class LoginOutcome {
  const LoginOutcome();

  static LoginOutcome fromJson(Map<String, dynamic> data) {
    if (data['mfa_required'] == true) {
      return MfaChallenge(data['challenge'] as String);
    }

    return LoginResult.fromJson(data);
  }
}

class LoginResult extends LoginOutcome {
  const LoginResult(this.token, this.profile, {this.mfaSetupRequired = false});

  factory LoginResult.fromJson(Map<String, dynamic> data) => LoginResult(
        data['token'] as String,
        EmployeeProfile.fromJson(data['employee'] as Map<String, dynamic>),
        mfaSetupRequired: data['mfa_setup_required'] == true,
      );

  final String token;
  final EmployeeProfile profile;

  /// Akun atasan yang belum memasang 2FA: aplikasi hanya membuka halaman Pasang 2FA.
  final bool mfaSetupRequired;
}

class MfaChallenge extends LoginOutcome {
  const MfaChallenge(this.challenge);

  final String challenge;
}

class AuthRepository {
  AuthRepository(this._dio);

  final Dio _dio;

  Future<LoginOutcome> login(String nip, String password) => guardApi(() async {
        final response = await _dio.post<Map<String, dynamic>>(
          '/auth/login',
          data: {'nip': nip, 'password': password, 'device_name': 'android'},
        );

        return LoginOutcome.fromJson(response.data!);
      });

  /// Tukar kode dari tautan balik Google dengan token; [verifier] adalah pasangan PKCE milik HP ini.
  Future<LoginOutcome> googleExchange(String code, String verifier) => guardApi(() async {
        final response = await _dio.post<Map<String, dynamic>>(
          '/auth/google/exchange',
          data: {'code': code, 'code_verifier': verifier, 'device_name': 'android'},
        );

        return LoginOutcome.fromJson(response.data!);
      });

  /// Langkah kedua login: kode 6 angka dari Google Authenticator atau kode pemulihan.
  Future<LoginResult> verifyTwoFactor(String challenge, String code) => guardApi(() async {
        final response = await _dio.post<Map<String, dynamic>>(
          '/auth/2fa',
          data: {'challenge': challenge, 'code': code},
        );

        return LoginResult.fromJson(response.data!);
      });

  Future<void> logout() => guardApi(() => _dio.post<void>('/auth/logout'));

  /// Daftarkan (atau hapus, bila null) token Firebase HP ini untuk notifikasi dari server.
  Future<void> registerDevice(String? token) =>
      guardApi(() => _dio.put<void>('/me/device-token', data: {'token': token}));

  Future<EmployeeProfile> me() => guardApi(() async {
        final response = await _dio.get<Map<String, dynamic>>('/me');

        return EmployeeProfile.fromJson(response.data!['data'] as Map<String, dynamic>);
      });

  Future<EmployeeProfile> updatePhoto(String filePath) => guardApi(() async {
        final response = await _dio.post<Map<String, dynamic>>(
          '/me/photo',
          data: FormData.fromMap({'photo': await MultipartFile.fromFile(filePath, filename: 'profil.jpg')}),
        );

        return EmployeeProfile.fromJson(response.data!['data'] as Map<String, dynamic>);
      });

  Future<void> updatePassword({
    required String currentPassword,
    required String password,
  }) =>
      guardApi(() => _dio.put<void>('/me/password', data: {
            'current_password': currentPassword,
            'password': password,
            'password_confirmation': password,
          }));
}

final authRepositoryProvider = Provider<AuthRepository>((ref) => AuthRepository(ref.watch(dioProvider)));
