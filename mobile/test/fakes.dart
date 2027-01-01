import 'package:dio/dio.dart';
import 'package:zguard/core/api_client.dart';
import 'package:zguard/core/models.dart';

import 'fixtures/api_fixtures.dart';
import 'package:zguard/core/token_storage.dart';
import 'package:zguard/features/assets/assets_repository.dart';
import 'package:zguard/features/auth/auth_repository.dart';
import 'package:zguard/features/home/home_repository.dart';
import 'package:zguard/features/patrol/patrol_models.dart';
import 'package:zguard/features/patrol/patrol_repository.dart';
import 'package:zguard/features/payslips/payslip_models.dart';
import 'package:zguard/features/payslips/payslips_repository.dart';
import 'package:zguard/features/requests/request_models.dart';
import 'package:zguard/features/requests/requests_repository.dart';

class MemoryTokenStorage implements TokenStorage {
  MemoryTokenStorage([this.token]);

  String? token;

  @override
  Future<void> delete() async => token = null;

  @override
  Future<String?> read() async => token;

  @override
  Future<void> write(String token) async => this.token = token;
}

const profileJson = {
  'id': 2,
  'nip': 'A0225',
  'name': 'Sarifudin',
  'call_name': 'Udin',
  'photo_url': null,
  'position': 'Anggota',
  'department': 'Security Services',
  'branch': 'Head Office Jakarta',
  'area': {
    'id': 1,
    'name': 'Head Office',
    'address': 'Jl. Raya Cilandak KKO No. 1',
    'latitude': -6.2915,
    'longitude': 106.8075,
    'radius_m': 100,
  },
  'employment_status': 'Kontrak',
  'join_date': '2020-01-01',
  'contract_end': '2027-12-31',
  'phone': '081234567890',
  'supervisor': {'name': 'Budi Santoso', 'phone': null},
};

class FakeAuthRepository extends AuthRepository {
  FakeAuthRepository() : super(Dio());

  String? lastNip;

  @override
  Future<LoginResult> login(String nip, String password) async {
    lastNip = nip;
    if (password != 'password') {
      throw const ApiException('NIP atau password salah.', statusCode: 422);
    }

    return LoginResult('1|token', EmployeeProfile.fromJson(profileJson));
  }

  @override
  Future<EmployeeProfile> me() async => EmployeeProfile.fromJson(profileJson);

  @override
  Future<void> logout() async {}

  @override
  Future<void> registerDevice(String? token) async {}
}

/// Jadwal patroli hari ini di memori (bawaan: belum absen, jadi tanpa ronde).
class FakePatrolRepository extends PatrolRepository {
  FakePatrolRepository([Map<String, dynamic>? today])
      : _today = today ?? const {'is_checked_in': false, 'message': 'Absen masuk dulu untuk mulai patroli.', 'rounds': <Object>[]},
        super(Dio());

  final Map<String, dynamic> _today;

  @override
  Future<PatrolToday> today() async => PatrolToday.fromJson(_today);
}

class FakeHomeRepository extends HomeRepository {
  FakeHomeRepository(this.data) : super(Dio());

  final Map<String, dynamic> data;

  @override
  Future<HomeData> fetch({int? month, int? year}) async => HomeData.fromJson(data);
}

/// Repository pengajuan di memori: mencatat aksi agar bisa diperiksa test.
class FakeRequestsRepository extends RequestsRepository {
  FakeRequestsRepository({List<Map<String, dynamic>>? inbox, List<Map<String, dynamic>>? mine, this.unread = 1})
      : inbox = inbox ?? [leaveRequestJson(canApprove: true)],
        mine = mine ?? [leaveRequestJson(id: 21, canEdit: true)],
        super(Dio());

  final List<Map<String, dynamic>> inbox;
  final List<Map<String, dynamic>> mine;
  int unread;

  final approved = <(RequestKind, int, String?)>[];
  final rejected = <(RequestKind, int, String)>[];
  final created = <(RequestKind, Map<String, Object?>)>[];
  final updated = <(RequestKind, int, Map<String, Object?>)>[];

  Map<String, dynamic> _find(int id) => [...inbox, ...mine].firstWhere((r) => r['id'] == id);

  RequestResult _result(String message, Map<String, dynamic> json) =>
      RequestResult(message, EmployeeRequest.fromJson(json));

  @override
  Future<List<EmployeeRequest>> list(RequestKind kind, {RequestStatus? status}) async => mine
      .where((r) => r['type'] == kind.apiValue && (status == null || r['status'] == status.name))
      .map(EmployeeRequest.fromJson)
      .toList();

  @override
  Future<EmployeeRequest> show(RequestKind kind, int id) async => EmployeeRequest.fromJson(_find(id));

  @override
  Future<RequestResult> create(RequestKind kind, Map<String, Object?> fields, {PickedAttachment? attachment}) async {
    created.add((kind, fields));
    return _result('Pengajuan terkirim dan menunggu persetujuan.', leaveRequestJson(id: 99, canEdit: true));
  }

  @override
  Future<RequestResult> update(RequestKind kind, int id, Map<String, Object?> fields, {PickedAttachment? attachment}) async {
    updated.add((kind, id, fields));
    return _result('Pengajuan diperbarui.', _find(id));
  }

  @override
  Future<RequestResult> cancel(RequestKind kind, int id) async => _result('Pengajuan dibatalkan.', _find(id));

  @override
  Future<List<LeaveType>> leaveTypes() async => leaveTypesJson.map(LeaveType.fromJson).toList();

  @override
  Future<LeaveBalance> leaveBalance({int? year}) async => LeaveBalance.fromJson(leaveBalanceJson);

  void _decide(int id, Map<String, dynamic> json) {
    final index = inbox.indexWhere((r) => r['id'] == id);
    inbox[index] = json;
  }

  @override
  Future<ExpenditureOptions> expenditureOptions() async => ExpenditureOptions.fromJson(expenditureOptionsJson);

  @override
  Future<List<EmployeeRequest>> approvalInbox() async =>
      inbox.where((r) => r['can_approve'] == true).map(EmployeeRequest.fromJson).toList();

  @override
  Future<List<EmployeeRequest>> approvalHistory() async => const [];

  @override
  Future<RequestResult> approve(RequestKind kind, int id, {String? note}) async {
    approved.add((kind, id, note));
    _decide(id, leaveRequestJson(id: id, status: 'approved'));
    return _result('Pengajuan disetujui.', _find(id));
  }

  @override
  Future<RequestResult> reject(RequestKind kind, int id, {required String note}) async {
    rejected.add((kind, id, note));
    _decide(id, leaveRequestJson(id: id, status: 'rejected'));
    return _result('Pengajuan ditolak.', _find(id));
  }

  @override
  Future<NotificationPage> notifications() async => NotificationPage(
        items: [AppNotification.fromJson(unread > 0 ? notificationJson : {...notificationJson, 'read_at': '2026-12-14T22:00:00+07:00'})],
        unread: unread,
      );

  @override
  Future<void> markNotificationsRead({List<String>? ids}) async => unread = 0;
}

class FakePayslipsRepository extends PayslipsRepository {
  FakePayslipsRepository({List<Map<String, dynamic>>? payslips}) : payslips = payslips ?? [payslipJson()], super(Dio());

  final List<Map<String, dynamic>> payslips;
  final opened = <int>[];

  @override
  Future<List<Payslip>> list() async => payslips.map(Payslip.fromJson).toList();

  @override
  Future<Payslip> show(int id) async => Payslip.fromJson(payslipJson(id: id, viewed: true, withItems: true));

  @override
  Future<LoanSummary> loanSummary() async => LoanSummary.fromJson(loanSummaryJson);

  @override
  Future<String?> openPdf(Payslip payslip) async {
    opened.add(payslip.id);
    return null;
  }
}

class FakeAssetsRepository extends AssetsRepository {
  FakeAssetsRepository({List<Map<String, dynamic>>? assets}) : assets = assets ?? [heldAssetJson()], super(Dio());

  final List<Map<String, dynamic>> assets;
  final confirmed = <int>[];

  @override
  Future<List<HeldAsset>> mine() async => assets.map(HeldAsset.fromJson).toList();

  @override
  Future<String> confirm(int assignmentId) async {
    confirmed.add(assignmentId);
    final index = assets.indexWhere((a) => a['assignment_id'] == assignmentId);
    assets[index] = heldAssetJson(assignmentId: assignmentId, confirmed: true);

    return 'Serah terima aset dikonfirmasi.';
  }
}
