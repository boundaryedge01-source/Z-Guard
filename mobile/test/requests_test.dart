import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:material_ui/material_ui.dart';
import 'package:zguard/app.dart';
import 'package:zguard/core/branding.dart';
import 'package:zguard/core/models.dart';
import 'package:zguard/core/token_storage.dart';
import 'package:zguard/features/auth/auth_repository.dart';
import 'package:zguard/features/home/home_repository.dart';
import 'package:zguard/features/patrol/patrol_repository.dart';
import 'package:zguard/features/requests/request_form_page.dart';
import 'package:zguard/features/requests/request_models.dart';
import 'package:zguard/features/requests/requests_repository.dart';

import 'fakes.dart';
import 'fixtures/api_fixtures.dart';

void main() {
  setUpAll(() => initializeDateFormatting('id_ID'));

  group('models', () {
    test('parses a leave request with its approval steps', () {
      final request = EmployeeRequest.fromJson(leaveRequestJson(canApprove: true));

      expect(request.kind, RequestKind.leave);
      expect(request.status, RequestStatus.pending);
      expect(request.leaveTypeName, 'Cuti tahunan');
      expect(request.leaveTypeId, 1);
      expect(request.detailDate('start_date'), DateTime(2026, 12, 21));
      expect(request.steps, hasLength(2));
      expect(request.currentStep?.label, 'Atasan langsung (Budi Santoso)');
      expect(request.canApprove, isTrue);
      expect(request.submittedAt, DateTime.utc(2026, 12, 14, 21, 8));
    });

    test('parses overtime details, leave balance, types and notifications', () {
      final overtime = EmployeeRequest.fromJson(overtimeRequestJson);
      expect(overtime.kind, RequestKind.overtime);
      expect(overtime.detail('hours_label'), '2,5');
      expect(overtime.currentStep, isNull);
      expect(overtime.attachmentUrl, isNotNull);

      final balance = LeaveBalance.fromJson(leaveBalanceJson);
      expect(balance.remaining, 7);
      expect(balance.notYetEligible, isFalse);
      expect(
        LeaveBalance.fromJson({...leaveBalanceJson, 'entitlement': 0, 'eligible_from': '2027-03-01'}).notYetEligible,
        isTrue,
      );

      expect(LeaveType.fromJson(leaveTypesJson[1]).requiresAttachment, isTrue);

      final notification = AppNotification.fromJson(notificationJson);
      expect(notification.requestKind, RequestKind.leave);
      expect(notification.requestId, 12);
      expect(notification.isRead, isFalse);
    });

    test('maps request kinds from api values and paths', () {
      expect(RequestKind.parse('attendance_correction'), RequestKind.attendanceCorrection);
      expect(RequestKind.parse('overtime-requests'), RequestKind.overtime);
      expect(HomeData.fromJson(homeResponse(pendingApprovals: 3, isApprover: true)).pendingApprovals, 3);
    });
  });

  Future<FakeRequestsRepository> pumpApp(WidgetTester tester, {Map<String, dynamic>? home, FakeRequestsRepository? requests}) async {
    tester.view.physicalSize = const Size(1080, 2400);
    tester.view.devicePixelRatio = 2.5;
    addTearDown(tester.view.reset);

    final repository = requests ?? FakeRequestsRepository();
    await tester.pumpWidget(
      ProviderScope(
        retry: (_, _) => null,
        overrides: [
          ...appOverrides,
          tokenStorageProvider.overrideWithValue(MemoryTokenStorage('1|token')),
          authRepositoryProvider.overrideWithValue(FakeAuthRepository()),
          homeRepositoryProvider.overrideWithValue(FakeHomeRepository(home ?? homeResponse())),
          patrolRepositoryProvider.overrideWithValue(FakePatrolRepository()),
          brandingProvider.overrideWith((ref) async => null),
          requestsRepositoryProvider.overrideWithValue(repository),
          correctionShiftsProvider.overrideWith((ref) async => const <Shift>[]),
        ],
        child: const ZGuardApp(),
      ),
    );
    await tester.pumpAndSettle();

    return repository;
  }

  testWidgets('hides the approval menu from employees without a team', (tester) async {
    await pumpApp(tester);

    expect(find.text('Izin & Cuti'), findsOneWidget);
    expect(find.text('Approval'), findsNothing);
  });

  testWidgets('approves a request from the inbox with a note', (tester) async {
    final repository = await pumpApp(tester, home: homeResponse(pendingApprovals: 1, isApprover: true));

    await tester.tap(find.text('Approval'));
    await tester.pumpAndSettle();
    expect(find.text('Sarifudin'), findsOneWidget);
    expect(find.text('Menunggu: Atasan langsung (Budi Santoso)'), findsOneWidget);

    await tester.tap(find.text('Sarifudin'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Setujui'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('decision-note')), 'Silakan');
    await tester.tap(find.widgetWithText(FilledButton, 'Setujui').last);
    await tester.pumpAndSettle();

    expect(repository.approved, [(RequestKind.leave, 12, 'Silakan')]);
    expect(find.text('Pengajuan disetujui.'), findsOneWidget);
    expect(find.widgetWithText(FilledButton, 'Setujui'), findsNothing);

    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();
    expect(find.text('Tidak ada pengajuan yang menunggu keputusan Anda.'), findsOneWidget);
  });

  testWidgets('requires a reason before rejecting', (tester) async {
    final repository = await pumpApp(tester, home: homeResponse(pendingApprovals: 1, isApprover: true));

    await tester.tap(find.text('Approval'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Sarifudin'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(OutlinedButton, 'Tolak'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Tolak'));
    await tester.pumpAndSettle();

    expect(find.text('Alasan penolakan wajib diisi.'), findsOneWidget);
    expect(repository.rejected, isEmpty);

    await tester.enterText(find.byKey(const Key('decision-note')), 'Personel kurang');
    await tester.tap(find.widgetWithText(FilledButton, 'Tolak'));
    await tester.pumpAndSettle();

    expect(repository.rejected, [(RequestKind.leave, 12, 'Personel kurang')]);
  });

  testWidgets('shows the leave balance and validates an empty leave form', (tester) async {
    final repository = await pumpApp(tester);

    await tester.tap(find.text('Izin & Cuti'));
    await tester.pumpAndSettle();
    expect(find.text('7 hari'), findsOneWidget);
    expect(find.text('Cuti tahunan'), findsOneWidget);

    await tester.tap(find.text('Ajukan izin / cuti'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Kirim pengajuan'));
    await tester.pumpAndSettle();

    expect(find.text('Pilih jenis izin.'), findsOneWidget);
    expect(find.text('Pilih tanggal mulai.'), findsOneWidget);
    expect(find.text('Alasan wajib diisi.'), findsOneWidget);
    expect(repository.created, isEmpty);

    await tester.tap(find.byKey(const Key('leave_type')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Sakit dengan surat dokter').last);
    await tester.pumpAndSettle();

    expect(find.text('Jenis izin ini wajib melampirkan bukti.'), findsOneWidget);
    expect(find.text('Lampiran (wajib)'), findsOneWidget);
  });

  testWidgets('edits a pending leave request and sends the prefilled fields', (tester) async {
    final repository = await pumpApp(tester);

    await tester.tap(find.text('Izin & Cuti'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Cuti tahunan'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Ubah'));
    await tester.pumpAndSettle();

    await tester.enterText(find.byKey(const Key('reason')), 'Acara keluarga besar');
    await tester.tap(find.text('Simpan perubahan'));
    await tester.pumpAndSettle();

    expect(repository.updated, hasLength(1));
    final (kind, id, fields) = repository.updated.single;
    expect(kind, RequestKind.leave);
    expect(id, 21);
    expect(fields, {
      'leave_type_id': 1,
      'start_date': '2026-12-21',
      'end_date': '2026-12-22',
      'reason': 'Acara keluarga besar',
    });
  });

  testWidgets('opens notifications from the bell and marks them read', (tester) async {
    final repository = await pumpApp(tester, home: homeResponse(unreadNotifications: 1));

    await tester.tap(find.byTooltip('Notifikasi'));
    await tester.pumpAndSettle();
    expect(find.text('Pengajuan menunggu persetujuan'), findsOneWidget);

    await tester.tap(find.text('Tandai semua dibaca'));
    await tester.pumpAndSettle();

    expect(repository.unread, 0);
    expect(find.text('Tandai semua dibaca'), findsNothing);
  });
}
