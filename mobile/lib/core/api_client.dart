import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'config.dart';

/// Kesalahan dari API dengan pesan yang siap ditampilkan ke pengguna.
class ApiException implements Exception {
  const ApiException(this.message, {this.reason, this.statusCode, this.data = const {}});

  factory ApiException.fromDio(DioException error) {
    final response = error.response;
    if (response == null) {
      return const ApiException(
        'Tidak dapat terhubung ke server. Periksa koneksi internet Anda.',
        reason: 'network',
      );
    }

    final body = response.data;
    final data = body is Map<String, dynamic> ? body : const <String, dynamic>{};
    final statusCode = response.statusCode;

    String? message;
    final errors = data['errors'];
    if (errors is Map && errors.isNotEmpty) {
      final first = errors.values.first;
      message = first is List && first.isNotEmpty ? first.first.toString() : first.toString();
    }
    message ??= data['message'] as String?;

    if (statusCode == 401) {
      message = 'Sesi Anda berakhir. Silakan login kembali.';
    } else if (statusCode != null && statusCode >= 500) {
      message = 'Terjadi gangguan pada server. Coba lagi beberapa saat.';
    }

    return ApiException(
      message ?? 'Terjadi kesalahan ($statusCode).',
      reason: data['reason'] as String?,
      statusCode: statusCode,
      data: data,
    );
  }

  final String message;
  final String? reason;
  final int? statusCode;
  final Map<String, dynamic> data;

  bool get isUnauthorized => statusCode == 401;

  @override
  String toString() => message;
}

/// Token yang sedang dipakai untuk request (diisi oleh AuthController).
class AuthTokenNotifier extends Notifier<String?> {
  @override
  String? build() => null;

  void set(String? token) => state = token;
}

final authTokenProvider = NotifierProvider<AuthTokenNotifier, String?>(AuthTokenNotifier.new);

/// Dipanggil saat server membalas 401, mis. password direset admin.
typedef UnauthorizedHandler = void Function();

final unauthorizedHandlerProvider = Provider<UnauthorizedHandler>((ref) => () {});

/// Dipanggil saat server membalas 403 `mfa_setup_required`: akun atasan wajib memasang 2FA dulu.
final mfaSetupRequiredHandlerProvider = Provider<void Function()>((ref) => () {});

final dioProvider = Provider<Dio>((ref) {
  final dio = Dio(
    BaseOptions(
      baseUrl: AppConfig.apiUrl,
      connectTimeout: const Duration(seconds: 15),
      receiveTimeout: const Duration(seconds: 30),
      sendTimeout: const Duration(seconds: 60),
      headers: {'Accept': 'application/json'},
    ),
  );

  dio.interceptors.add(
    InterceptorsWrapper(
      onRequest: (options, handler) {
        final token = ref.read(authTokenProvider);
        if (token != null) {
          options.headers['Authorization'] = 'Bearer $token';
        }
        handler.next(options);
      },
      onError: (error, handler) {
        final isLogin = error.requestOptions.path.endsWith('auth/login');
        if (error.response?.statusCode == 401 && !isLogin) {
          ref.read(unauthorizedHandlerProvider)();
        }
        final body = error.response?.data;
        if (error.response?.statusCode == 403 && body is Map && body['reason'] == 'mfa_setup_required') {
          ref.read(mfaSetupRequiredHandlerProvider)();
        }
        handler.next(error);
      },
    ),
  );

  return dio;
});

/// Jalankan request dan ubah DioException menjadi ApiException.
Future<T> guardApi<T>(Future<T> Function() request) async {
  try {
    return await request();
  } on DioException catch (error) {
    throw ApiException.fromDio(error);
  }
}
