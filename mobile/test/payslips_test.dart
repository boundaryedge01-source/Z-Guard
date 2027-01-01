import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:material_ui/material_ui.dart';
import 'package:zguard/app.dart';
import 'package:zguard/core/branding.dart';
import 'package:zguard/core/format.dart';
import 'package:zguard/core/models.dart';
import 'package:zguard/core/token_storage.dart';
import 'package:zguard/features/auth/auth_repository.dart';
import 'package:zguard/features/home/home_repository.dart';
import 'package:zguard/features/patrol/patrol_repository.dart';
import 'package:zguard/features/payslips/payslip_models.dart';
import 'package:zguard/features/payslips/payslips_repository.dart';
import 'package:zguard/features/requests/request_form_page.dart';
import 'package:zguard/features/requests/request_models.dart';
import 'package:zguard/features/requests/requests_repository.dart';

import 'fakes.dart';
import 'fixtures/api_fixtures.dart';

void main() {
  setUpAll(() => initializeDateFormatting('id_ID'));

  group('models', () {
    test('parses a payslip with its lines, warnings and money format', () {
      final payslip = Payslip.fromJson(payslipJson(withItems: true));

      expect(payslip.periodLabel, 'Desember 2026');
      expect(payslip.isNew, isTrue);
      expect(payslip.linesOf(PayslipLineType.earning), hasLength(3));
      expect(payslip.linesOf(PayslipLineType.deduction).map((l) => l.code), ['PPH21', 'KASBON']);
      expect(payslip.linesOf(PayslipLineType.company).single.amount, 220000);
      expect(payslip.warnings, hasLength(1));
      expect(Payslip.fromJson(payslipJson()).lines, isEmpty);

      expect(Fmt.money(5123000), 'Rp 5.123.000');
      expect(Fmt.money(-50000), '-Rp 50.000');
      expect(Fmt.period('2027-02'), 'Februari 2027');
    });

    test('parses the loan summary and loan installments', () {
      final summary = LoanSummary.fromJson(loanSummaryJson);
      expect(summary.outstanding, 600000);
      expect(summary.nextPeriod, '2027-02');
      expect(summary.maxTenor, 6);
      expect(LoanSummary.fromJson({...loanSummaryJson, 'next_installment': null, 'max_amount': null}).maxAmount, isNull);

      final loan = EmployeeRequest.fromJson(loanRequestJson());
      expect(loan.kind, RequestKind.loan);
      expect(RequestKind.parse('loan-requests'), RequestKind.loan);
      expect(loan.installments, hasLength(4));
      expect(loan.installments.first.paid, isTrue);
    });
  });

  Future<(FakePayslipsRepository, FakeRequestsRepository)> pumpApp(WidgetTester tester, {List<Map<String, dynamic>>? mine}) async {
    tester.view.physicalSize = const Size(1080, 2400);
    tester.view.devicePixelRatio = 2.5;
    addTearDown(tester.view.reset);

    final payslips = FakePayslipsRepository();
    final requests = FakeRequestsRepository(mine: mine);
    await tester.pumpWidget(
      ProviderScope(
        retry: (_, _) => null,
        overrides: [
          ...appOverrides,
          tokenStorageProvider.overrideWithValue(MemoryTokenStorage('1|token')),
          authRepositoryProvider.overrideWithValue(FakeAuthRepository()),
          homeRepositoryProvider.overrideWithValue(FakeHomeRepository(homeResponse())),
          patrolRepositoryProvider.overrideWithValue(FakePatrolRepository()),
          brandingProvider.overrideWith((ref) async => null),
          requestsRepositoryProvider.overrideWithValue(requests),
          payslipsRepositoryProvider.overrideWithValue(payslips),
          correctionShiftsProvider.overrideWith((ref) async => const <Shift>[]),
        ],
        child: const ZGuardApp(),
      ),
    );
    await tester.pumpAndSettle();

    return (payslips, requests);
  }

  testWidgets('opens a payslip from the home menu and downloads its pdf', (tester) async {
    final (payslips, _) = await pumpApp(tester);

    await tester.scrollUntilVisible(find.text('Slip Gaji'), 200, scrollable: find.byType(Scrollable).first);
    await tester.ensureVisible(find.text('Slip Gaji'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Slip Gaji'));
    await tester.pumpAndSettle();
    expect(find.text('Desember 2026'), findsOneWidget);
    expect(find.text('Diterima Rp 5.123.000'), findsOneWidget);
    expect(find.text('Baru'), findsOneWidget);

    await tester.tap(find.text('Desember 2026'));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('payslip-net')), findsOneWidget);
    expect(find.text('Rp 5.123.000'), findsOneWidget);
    expect(find.text('Gaji pokok'), findsOneWidget);
    expect(find.text('22 hari'), findsOneWidget);
    expect(find.text('Status PTKP belum diisi, dihitung sebagai TK/0.'), findsOneWidget);

    await tester.tap(find.text('Unduh PDF'));
    await tester.pumpAndSettle();
    expect(payslips.opened, [31]);
  });

  testWidgets('shows the loan balance and validates a new loan request', (tester) async {
    final (_, requests) = await pumpApp(tester, mine: [loanRequestJson()]);

    await tester.scrollUntilVisible(find.text('Kasbon'), 200, scrollable: find.byType(Scrollable).first);
    await tester.ensureVisible(find.text('Kasbon'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Kasbon'));
    await tester.pumpAndSettle();
    expect(find.text('Sisa kasbon'), findsOneWidget);
    expect(find.text('Rp 600.000'), findsOneWidget);
    expect(find.text('Cicilan berikutnya Rp 200.000 pada gaji Februari 2027.'), findsOneWidget);

    await tester.tap(find.text('Ajukan kasbon'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Kirim pengajuan'));
    await tester.pumpAndSettle();
    expect(find.text('Isi nominal kasbon.'), findsOneWidget);
    expect(find.text('Keperluan wajib diisi.'), findsOneWidget);

    await tester.enterText(find.byKey(const Key('loan_amount')), '5000000');
    await tester.enterText(find.byKey(const Key('reason')), 'Biaya sekolah anak');
    await tester.tap(find.text('Kirim pengajuan'));
    await tester.pumpAndSettle();
    expect(find.text('Nominal kasbon maksimal Rp 3.000.000.'), findsOneWidget);
    expect(requests.created, isEmpty);

    await tester.enterText(find.byKey(const Key('loan_amount')), '1200000');
    await tester.tap(find.byKey(const Key('loan_tenor')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('4 bulan').last);
    await tester.pumpAndSettle();
    expect(find.text('Perkiraan potongan Rp 300.000 per bulan.'), findsOneWidget);

    await tester.tap(find.text('Kirim pengajuan'));
    await tester.pumpAndSettle();
    expect(requests.created, hasLength(1));
    final (kind, fields) = requests.created.single;
    expect(kind, RequestKind.loan);
    expect(fields, {'amount': 1200000, 'tenor_months': 4, 'reason': 'Biaya sekolah anak'});
  });

  testWidgets('shows the installment schedule of an approved loan', (tester) async {
    await pumpApp(tester, mine: [loanRequestJson()]);

    await tester.scrollUntilVisible(find.text('Kasbon'), 200, scrollable: find.byType(Scrollable).first);
    await tester.ensureVisible(find.text('Kasbon'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Kasbon'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Rp 800.000, dicicil 4 bulan'));
    await tester.pumpAndSettle();

    expect(find.text('Rp 800.000'), findsOneWidget);
    expect(find.text('4 bulan'), findsOneWidget);
    expect(find.text('Jadwal potong gaji'), findsOneWidget);
    expect(find.text('Februari 2027'), findsOneWidget);
    expect(find.text('Keperluan'), findsOneWidget);
  });
}
