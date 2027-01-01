import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api_client.dart';
import '../../core/models.dart';
import '../../core/token_storage.dart';
import 'auth_repository.dart';
import 'google_sign_in.dart';

/// Sesi login. `profile` bisa null sesaat setelah aplikasi dibuka tanpa internet.
class AuthSession {
  const AuthSession({required this.token, this.profile, this.mfaSetupRequired = false});

  final String token;
  final EmployeeProfile? profile;

  /// Akun atasan yang belum memasang 2FA: hanya halaman Pasang 2FA yang bisa dibuka.
  final bool mfaSetupRequired;

  AuthSession copyWith({EmployeeProfile? profile, bool? mfaSetupRequired}) => AuthSession(
        token: token,
        profile: profile ?? this.profile,
        mfaSetupRequired: mfaSetupRequired ?? this.mfaSetupRequired,
      );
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
  /// Balas [MfaChallenge] bila akun memakai 2FA: layar berikutnya meminta kodenya.
  Future<MfaChallenge?> login(String nip, String password) async =>
      _finish(await _repository.login(nip.trim(), password));

  /// "Lanjutkan dengan Google". Null juga bila pengguna menutup browser (tanpa pesan galat).
  Future<MfaChallenge?> loginWithGoogle() async {
    final callback = await ref.read(googleBrowserFlowProvider).start();
    if (callback == null) {
      return null;
    }
    final error = callback.error;
    final code = callback.code;
    if (error != null || code == null) {
      throw ApiException(googleErrorMessage(error ?? ''));
    }

    return _finish(await _repository.googleExchange(code, callback.verifier));
  }

  /// Langkah kedua: kode Google Authenticator atau kode pemulihan.
  Future<void> verifyTwoFactor(String challenge, String code) async =>
      _start(await _repository.verifyTwoFactor(challenge, code.trim()));

  /// Server menolak karena akun atasan belum memasang 2FA.
  void requireMfaSetup() {
    final current = state.value;
    if (current != null && !current.mfaSetupRequired) {
      state = AsyncData(current.copyWith(mfaSetupRequired: true));
    }
  }

  void markMfaSetUp() {
    final current = state.value;
    if (current != null) {
      state = AsyncData(current.copyWith(mfaSetupRequired: false));
    }
  }

  Future<MfaChallenge?> _finish(LoginOutcome outcome) async {
    switch (outcome) {
      case MfaChallenge():
        return outcome;
      case LoginResult():
        await _start(outcome);

        return null;
    }
  }

  Future<void> _start(LoginResult result) async {
    await _storage.write(result.token);
    ref.read(authTokenProvider.notifier).set(result.token);
    state = AsyncData(AuthSession(
      token: result.token,
      profile: result.profile,
      mfaSetupRequired: result.mfaSetupRequired,
    ));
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
