import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api_client.dart';
import '../../core/models.dart';

class LoginResult {
  const LoginResult(this.token, this.profile);

  final String token;
  final EmployeeProfile profile;
}

class AuthRepository {
  AuthRepository(this._dio);

  final Dio _dio;

  Future<LoginResult> login(String nip, String password) => guardApi(() async {
        final response = await _dio.post<Map<String, dynamic>>(
          '/auth/login',
          data: {'nip': nip, 'password': password, 'device_name': 'android'},
        );
        final data = response.data!;

        return LoginResult(
          data['token'] as String,
          EmployeeProfile.fromJson(data['employee'] as Map<String, dynamic>),
        );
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
