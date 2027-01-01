import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:material_ui/material_ui.dart';
import 'package:zguard/app.dart';
import 'package:zguard/core/branding.dart';
import 'package:zguard/core/token_storage.dart';
import 'package:zguard/features/auth/auth_repository.dart';
import 'package:zguard/features/home/home_repository.dart';
import 'package:zguard/features/patrol/patrol_repository.dart';

import 'fakes.dart';
import 'fixtures/api_fixtures.dart';

void main() {
  setUpAll(() => initializeDateFormatting('id_ID'));

  Future<void> pumpApp(
    WidgetTester tester, {
    String? storedToken,
    Map<String, dynamic>? home,
    FakeAuthRepository? auth,
    Branding? branding,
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
          homeRepositoryProvider.overrideWithValue(FakeHomeRepository(home ?? homeResponse())),
          patrolRepositoryProvider.overrideWithValue(FakePatrolRepository()),
          brandingProvider.overrideWith((ref) async => branding),
        ],
        child: const ZGuardApp(),
      ),
    );
    await tester.pumpAndSettle();
  }

  testWidgets('shows the login screen when no session is stored', (tester) async {
    await pumpApp(tester);

    expect(find.text('Masuk ke ALTERA dengan NIP dan password dari HRD.'), findsOneWidget);
    expect(find.text('Masuk'), findsOneWidget);
  });

  testWidgets('shows the company branding from the server on the login screen', (tester) async {
    await pumpApp(
      tester,
      branding: const Branding(companyName: 'PT Acme Security', brandName: 'Acme Guard', primaryColor: '#B91C1C'),
    );

    expect(find.text('Masuk ke Acme Guard dengan NIP dan password dari HRD.'), findsOneWidget);
    expect(find.text('PT Acme Security'), findsOneWidget);
  });

  testWidgets('validates empty login fields', (tester) async {
    await pumpApp(tester);

    await tester.tap(find.text('Masuk'));
    await tester.pumpAndSettle();

    expect(find.text('NIP wajib diisi.'), findsOneWidget);
    expect(find.text('Password wajib diisi.'), findsOneWidget);
  });

  testWidgets('shows the server message on a wrong password', (tester) async {
    await pumpApp(tester);

    await tester.enterText(find.byKey(const Key('nip')), 'A0225');
    await tester.enterText(find.byKey(const Key('password')), 'salah');
    await tester.tap(find.text('Masuk'));
    await tester.pumpAndSettle();

    expect(find.text('NIP atau password salah.'), findsOneWidget);
  });

  testWidgets('logs in with NIP and opens the home screen', (tester) async {
    final auth = FakeAuthRepository();
    await pumpApp(tester, auth: auth);

    await tester.enterText(find.byKey(const Key('nip')), ' A0225 ');
    await tester.enterText(find.byKey(const Key('password')), 'password');
    await tester.tap(find.text('Masuk'));
    await tester.pumpAndSettle();

    expect(auth.lastNip, 'A0225');
    expect(find.text('Selamat Pagi, Udin'), findsOneWidget);
    expect(find.text('Absen Masuk'), findsOneWidget);
  });

  testWidgets('home shows the open attendance, check-out button and month summary', (tester) async {
    await pumpApp(tester, storedToken: '1|token', home: homeResponse(checkedIn: true));

    expect(find.text('CMO Malam: 20:00 - 08:00'), findsOneWidget);
    expect(find.text('01.38'), findsOneWidget);
    expect(find.text('Absen Pulang'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Rekap Desember 2026'), 200, scrollable: find.byType(Scrollable).first);
    await tester.ensureVisible(find.text('Rekap Desember 2026'));
    await tester.pumpAndSettle();
    expect(find.text('Rekap Desember 2026'), findsOneWidget);
    expect(find.text('7'), findsOneWidget);
    expect(find.text('Beranda'), findsOneWidget);
  });

  testWidgets('payroll menus are active on the home screen', (tester) async {
    await pumpApp(tester, storedToken: '1|token');

    await tester.scrollUntilVisible(find.text('Kasbon'), 200, scrollable: find.byType(Scrollable).first);
    await tester.ensureVisible(find.text('Kasbon'));
    await tester.pumpAndSettle();
    expect(find.text('Slip Gaji'), findsOneWidget);
    expect(find.text('Kasbon'), findsOneWidget);
    expect(find.text('Segera'), findsNothing);
  });
}

