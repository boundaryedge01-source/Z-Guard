import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api_client.dart';
import '../../core/models.dart';
import '../../core/token_storage.dart';
import 'auth_repository.dart';

/// Sesi login. `profile` bisa null sesaat setelah aplikasi dibuka tanpa internet.
class AuthSession {
  const AuthSession({required this.token, this.profile});

  final String token;
  final EmployeeProfile? profile;

  AuthSession copyWith({EmployeeProfile? profile}) => AuthSession(token: token, profile: profile ?? this.profile);
}

class AuthController extends AsyncNotifier<AuthSession?> {
  TokenStorage get _storage => ref.read(tokenStorageProvider);

  AuthRepository get _repository => ref.read(authRepositoryProvider);

  @override
  Future<AuthSession?> build() async {
    final token = await _storage.read();
    if (token == null) {
      return null;
    }
    ref.read(authTokenProvider.notifier).set(token);

    try {
      return AuthSession(token: token, profile: await _repository.me());
    } on ApiException catch (error) {
      if (error.isUnauthorized) {
        await _clear();

        return null;
      }

      // Tetap masuk walau offline; profil dimuat ulang nanti.
      return AuthSession(token: token);
    }
  }

  /// Login dengan NIP. Melempar [ApiException] bila gagal agar form bisa menampilkan pesan.
  Future<void> login(String nip, String password) async {
    final result = await _repository.login(nip.trim(), password);
    await _storage.write(result.token);
    ref.read(authTokenProvider.notifier).set(result.token);
    state = AsyncData(AuthSession(token: result.token, profile: result.profile));
  }

  Future<void> logout() async {
    try {
      // Hentikan notifikasi ke HP ini sebelum token login dicabut.
      await _repository.registerDevice(null);
      await _repository.logout();
    } on ApiException {
      // Token tetap dihapus dari HP walau server tidak terjangkau.
    }
    await _clear();
    state = const AsyncData(null);
  }

  /// Dipanggil saat API membalas 401 (token dicabut / password direset).
  Future<void> sessionExpired() async {
    if (state.value == null) {
      return;
    }
    await _clear();
    state = const AsyncData(null);
  }

  Future<void> refreshProfile() async {
    final current = state.value;
    if (current == null) {
      return;
    }
    final profile = await _repository.me();
    state = AsyncData(current.copyWith(profile: profile));
  }

  void updateProfile(EmployeeProfile profile) {
    final current = state.value;
    if (current != null) {
      state = AsyncData(current.copyWith(profile: profile));
    }
  }

  Future<void> _clear() async {
    await _storage.delete();
    ref.read(authTokenProvider.notifier).set(null);
  }
}

final authControllerProvider = AsyncNotifierProvider<AuthController, AuthSession?>(AuthController.new);
