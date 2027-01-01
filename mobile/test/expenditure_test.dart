import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:material_ui/material_ui.dart';
import 'package:zguard/app.dart';
import 'package:zguard/core/branding.dart';
import 'package:zguard/core/models.dart';
import 'package:zguard/core/token_storage.dart';
import 'package:zguard/features/assets/assets_repository.dart';
import 'package:zguard/features/auth/auth_repository.dart';
import 'package:zguard/features/home/home_repository.dart';
import 'package:zguard/features/patrol/patrol_repository.dart';
import 'package:zguard/features/payslips/payslips_repository.dart';
import 'package:zguard/features/requests/request_form_page.dart';
import 'package:zguard/features/requests/request_models.dart';
import 'package:zguard/features/requests/requests_repository.dart';

import 'fakes.dart';
import 'fixtures/api_fixtures.dart';

void main() {
  setUpAll(() => initializeDateFormatting('id_ID'));

  group('models', () {
    test('parses an expenditure request, its options and held assets', () {
      final request = EmployeeRequest.fromJson(expenditureRequestJson());
      expect(request.kind, RequestKind.expenditure);
      expect(RequestKind.parse('expenditure-requests'), RequestKind.expenditure);
      expect(request.expenditureItems, hasLength(2));
      expect(request.expenditureItems.first.subtotal, 3500000);

      final options = ExpenditureOptions.fromJson(expenditureOptionsJson);
      expect(options.categories.map((c) => c.kind), ['opex', 'capex']);
      expect(options.budgets['opex']?.remaining, 4000000);
      expect(options.budgets.containsKey('capex'), isFalse);

      final asset = HeldAsset.fromJson(heldAssetJson());
      expect(asset.code, 'AST-2027-0001');
      expect(asset.needsConfirmation, isTrue);
      expect(HeldAsset.fromJson(heldAssetJson(confirmed: true)).needsConfirmation, isFalse);
    });
  });

  Future<(FakeRequestsRepository, FakeAssetsRepository)> pumpApp(
    WidgetTester tester, {
    List<Map<String, dynamic>>? mine,
    List<Map<String, dynamic>>? inbox,
    bool approver = false,
  }) async {
    tester.view.physicalSize = const Size(1080, 2400);
    tester.view.devicePixelRatio = 2.5;
    addTearDown(tester.view.reset);

    final requests = FakeRequestsRepository(mine: mine, inbox: inbox);
    final assets = FakeAssetsRepository();
    await tester.pumpWidget(
      ProviderScope(
        retry: (_, _) => null,
        overrides: [
          ...appOverrides,
          tokenStorageProvider.overrideWithValue(MemoryTokenStorage('1|token')),
          authRepositoryProvider.overrideWithValue(FakeAuthRepository()),
          homeRepositoryProvider.overrideWithValue(FakeHomeRepository(homeResponse(isApprover: approver, pendingApprovals: approver ? 1 : 0))),
          patrolRepositoryProvider.overrideWithValue(FakePatrolRepository()),
          brandingProvider.overrideWith((ref) async => null),
          requestsRepositoryProvider.overrideWithValue(requests),
          payslipsRepositoryProvider.overrideWithValue(FakePayslipsRepository()),
          assetsRepositoryProvider.overrideWithValue(assets),
          correctionShiftsProvider.overrideWith((ref) async => const <Shift>[]),
        ],
        child: const ZGuardApp(),
      ),
    );
    await tester.pumpAndSettle();

    return (requests, assets);
  }

  Future<void> openFromProfile(WidgetTester tester, String menu) async {
    await tester.tap(find.text('Profil'));
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(find.text(menu), 200);
    await tester.ensureVisible(find.text(menu));
    await tester.pumpAndSettle();
    await tester.tap(find.text(menu));
    await tester.pumpAndSettle();
  }

  testWidgets('submits an expenditure with item lines and shows the budget', (tester) async {
    final (requests, _) = await pumpApp(tester, mine: [expenditureRequestJson()]);

    Future<void> visible(Finder finder) async {
      await tester.scrollUntilVisible(finder, 200, scrollable: find.byType(Scrollable).first);
      await tester.pumpAndSettle();
    }

    Future<void> submit() async {
      await visible(find.text('Kirim pengajuan'));
      await tester.tap(find.text('Kirim pengajuan'));
      await tester.pumpAndSettle();
    }

    await openFromProfile(tester, 'Pengajuan pengeluaran');
    expect(find.text('Seragam & perlengkapan personel, Rp 4.300.000'), findsOneWidget);

    await tester.tap(find.text('Ajukan pengeluaran'));
    await tester.pumpAndSettle();
    await submit();
    expect(find.text('Pilih kategori pengeluaran.'), findsOneWidget);
    expect(find.text('Isi minimal satu barang/jasa.'), findsOneWidget);
    expect(find.text('Keperluan wajib diisi.'), findsOneWidget);

    await visible(find.byKey(const Key('expenditure_category')));
    await tester.tap(find.byKey(const Key('expenditure_category')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Seragam & perlengkapan personel (OPEX (biaya))').last);
    await tester.pumpAndSettle();

    await visible(find.byKey(const Key('item_name_0')));
    await tester.enterText(find.byKey(const Key('item_name_0')), 'Seragam PDL');
    await tester.enterText(find.byKey(const Key('item_qty_0')), '10');
    await tester.enterText(find.byKey(const Key('item_price_0')), '350.000');
    await visible(find.text('Tambah barang'));
    await tester.tap(find.text('Tambah barang'));
    await tester.pumpAndSettle();
    await visible(find.byKey(const Key('item_qty_1')));
    await tester.enterText(find.byKey(const Key('item_name_1')), 'Sepatu PDL');
    await tester.enterText(find.byKey(const Key('item_qty_1')), '2');
    await tester.pumpAndSettle();
    await submit();
    expect(find.text('Setiap barang wajib punya nama, jumlah, dan harga satuan.'), findsOneWidget);

    await visible(find.byKey(const Key('item_price_1')));
    await tester.enterText(find.byKey(const Key('item_price_1')), '400000');
    await visible(find.byKey(const Key('vendor')));
    await tester.enterText(find.byKey(const Key('vendor')), 'Toko Seragam');
    await visible(find.byKey(const Key('reason')));
    await tester.enterText(find.byKey(const Key('reason')), 'Seragam personel baru');
    await tester.pumpAndSettle();
    await visible(find.text('Total Rp 4.300.000'));
    expect(find.text('Total Rp 4.300.000'), findsOneWidget);
    expect(find.textContaining('Melebihi sisa anggaran divisi (Rp 4.000.000)'), findsOneWidget);

    await submit();
    expect(requests.created, hasLength(1));
    final (kind, fields) = requests.created.single;
    expect(kind, RequestKind.expenditure);
    expect(fields, {
      'expenditure_category_id': 7,
      'vendor': 'Toko Seragam',
      'items': [
        {'name': 'Seragam PDL', 'qty': 10, 'price': 350000},
        {'name': 'Sepatu PDL', 'qty': 2, 'price': 400000},
      ],
      'reason': 'Seragam personel baru',
    });
  });

  testWidgets('shows expenditure items and the budget warning to an approver', (tester) async {
    await pumpApp(tester, inbox: [expenditureRequestJson(canApprove: true)], approver: true);

    await tester.tap(find.text('Approval'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Seragam & perlengkapan personel, Rp 4.300.000'));
    await tester.pumpAndSettle();

    expect(find.text('OPEX (biaya)'), findsOneWidget);
    expect(find.text('Toko Seragam'), findsOneWidget);
    expect(find.text('Seragam PDL\n10 x Rp 350.000'), findsOneWidget);
    expect(find.text('Rp 4.300.000'), findsOneWidget);
    expect(find.textContaining('Melebihi anggaran divisi sebesar Rp 300.000'), findsOneWidget);
    expect(find.text('Setujui'), findsOneWidget);
  });

  testWidgets('confirms receipt of an assigned asset', (tester) async {
    final (_, assets) = await pumpApp(tester);

    await openFromProfile(tester, 'Aset saya');
    expect(find.text('HT Motorola'), findsOneWidget);
    expect(find.text('HT-001'), findsOneWidget);

    await tester.tap(find.text('Konfirmasi terima'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Ya, sudah diterima'));
    await tester.pumpAndSettle();

    expect(assets.confirmed, [5]);
    expect(find.text('Konfirmasi terima'), findsNothing);
    expect(find.textContaining('Diterima'), findsOneWidget);
  });
}
