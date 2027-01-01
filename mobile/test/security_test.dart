import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:material_ui/material_ui.dart';
import 'package:zguard/app.dart';
import 'package:zguard/core/branding.dart';
import 'package:zguard/core/token_storage.dart';
import 'package:zguard/features/auth/auth_repository.dart';
import 'package:zguard/features/auth/google_sign_in.dart';
import 'package:zguard/features/home/home_repository.dart';
import 'package:zguard/features/patrol/patrol_repository.dart';
import 'package:zguard/features/security/security_repository.dart';

import 'fakes.dart';
import 'fixtures/api_fixtures.dart';

void main() {
  setUpAll(() => initializeDateFormatting('id_ID'));

  Future<void> pumpApp(
    WidgetTester tester, {
    FakeAuthRepository? auth,
    FakeGoogleFlow? google,
    FakeSecurityRepository? security,
    String? storedToken,
    bool googleLogin = true,
  }) async {
    tester.view.physicalSize = const Size(1080, 2400);
    tester.view.devicePixelRatio = 2.5;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(
      ProviderScope(
        retry: (_, _) => null,
        overrides: [
          ...appOverrides,
          tokenStorageProvider.overrideWithValue(MemoryTokenStorage(storedToken)),
          authRepositoryProvider.overrideWithValue(auth ?? FakeAuthRepository()),
          homeRepositoryProvider.overrideWithValue(FakeHomeRepository(homeResponse())),
          patrolRepositoryProvider.overrideWithValue(FakePatrolRepository()),
          securityRepositoryProvider.overrideWithValue(security ?? FakeSecurityRepository()),
          googleBrowserFlowProvider.overrideWithValue(google ?? FakeGoogleFlow(code: 'kode-google')),
          brandingProvider.overrideWith(
            (ref) async => Branding(companyName: 'PT Uji', brandName: 'ALTERA', primaryColor: '#1F3A5F', googleLogin: googleLogin),
          ),
        ],
        child: const ZGuardApp(),
      ),
    );
    await tester.pumpAndSettle();
  }

  test('computes the PKCE challenge from RFC 7636', () {
    expect(
      Pkce.challengeOf('dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk'),
      'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM',
    );
    final pair = Pkce.generate();
    expect(pair.verifier.length, greaterThanOrEqualTo(43));
    expect(Pkce.challengeOf(pair.verifier), pair.challenge);
  });

  testWidgets('hides the Google button when the company has not enabled it', (tester) async {
    await pumpApp(tester, googleLogin: false);

    expect(find.byKey(const Key('google-login')), findsNothing);
  });

  testWidgets('signs in with Google', (tester) async {
    final auth = FakeAuthRepository();
    await pumpApp(tester, auth: auth);

    await tester.tap(find.text('Lanjutkan dengan Google'));
    await tester.pumpAndSettle();

    expect(auth.lastGoogleCode, 'kode-google');
    expect(find.text('Masuk ke ALTERA dengan NIP dan password dari HRD.'), findsNothing);
  });

  testWidgets('explains how to link a Google account that is not linked yet', (tester) async {
    await pumpApp(tester, google: FakeGoogleFlow(error: 'not_linked'));

    await tester.tap(find.text('Lanjutkan dengan Google'));
    await tester.pumpAndSettle();

    expect(find.text('Akun Google ini belum tersambung. Masuk dengan NIP dulu, lalu hubungkan dari Profil.'), findsOneWidget);
  });

  testWidgets('asks for the 2FA code after the password', (tester) async {
    final auth = FakeAuthRepository(twoFactor: true);
    await pumpApp(tester, auth: auth);

    await tester.enterText(find.byKey(const Key('nip')), 'A0225');
    await tester.enterText(find.byKey(const Key('password')), 'password');
    await tester.tap(find.text('Masuk'));
    await tester.pumpAndSettle();

    expect(find.text('Verifikasi 2 langkah'), findsOneWidget);

    await tester.enterText(find.byKey(const Key('otp')), '000000');
    await tester.pumpAndSettle();
    expect(find.text('Kode salah atau sudah dipakai. Coba kode terbaru.'), findsOneWidget);

    await tester.enterText(find.byKey(const Key('otp')), '123456');
    await tester.pumpAndSettle();

    expect(auth.lastCode, '123456');
    expect(find.text('Verifikasi 2 langkah'), findsNothing);
  });

  testWidgets('accepts a recovery code instead of the authenticator code', (tester) async {
    final auth = FakeAuthRepository(twoFactor: true);
    await pumpApp(tester, auth: auth);

    await tester.tap(find.text('Lanjutkan dengan Google'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('HP hilang? Pakai kode pemulihan'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('recovery-code')), 'ABCDE-12345');
    await tester.tap(find.text('Verifikasi'));
    await tester.pumpAndSettle();

    expect(auth.lastCode, 'ABCDE-12345');
  });

  testWidgets('makes a supervisor set up 2FA before anything else', (tester) async {
    final security = FakeSecurityRepository();
    await pumpApp(tester, auth: FakeAuthRepository(mfaSetupRequired: true), security: security);

    await tester.enterText(find.byKey(const Key('nip')), 'A0100');
    await tester.enterText(find.byKey(const Key('password')), 'password');
    await tester.tap(find.text('Masuk'));
    await tester.pumpAndSettle();

    expect(find.text('Pasang 2FA'), findsOneWidget);
    expect(find.text('JBSW Y3DP EHPK 3PXP'), findsOneWidget);
    expect(find.byTooltip('Kembali'), findsNothing);

    await tester.enterText(find.byKey(const Key('setup-code')), '111111');
    await tester.tap(find.text('Aktifkan 2FA'));
    await tester.pumpAndSettle();
    expect(find.text('Kode tidak cocok. Pastikan jam HP otomatis, lalu ketik kode terbaru.'), findsOneWidget);

    await tester.enterText(find.byKey(const Key('setup-code')), '654321');
    await tester.tap(find.text('Aktifkan 2FA'));
    await tester.pumpAndSettle();

    expect(find.text('Verifikasi 2 langkah aktif'), findsOneWidget);
    expect(find.textContaining('KODE1-PULIH'), findsOneWidget);

    await tester.tap(find.text('Sudah saya catat'));
    await tester.pumpAndSettle();
    expect(find.text('Pasang 2FA'), findsNothing);
  });

  testWidgets('links a Google account from the profile', (tester) async {
    final google = FakeGoogleFlow(linkCode: 'kode-sambung');
    await pumpApp(tester, storedToken: '1|token', google: google);

    await tester.tap(find.text('Profil'));
    await tester.pumpAndSettle();
    expect(find.text('Belum tersambung. Hubungkan agar bisa masuk tanpa mengetik password.'), findsOneWidget);
    expect(find.text('Belum aktif. Tambah pengaman dengan Google Authenticator.'), findsOneWidget);

    await tester.ensureVisible(find.text('Hubungkan'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Hubungkan'));
    await tester.pumpAndSettle();

    expect(google.lastTicket, 'tiket-1');
    expect(find.text('Tersambung: udin@gmail.com'), findsOneWidget);
  });
}
