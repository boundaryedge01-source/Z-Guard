import 'package:dio/dio.dart';
import 'package:zguard/core/api_client.dart';
import 'package:zguard/core/models.dart';
import 'package:zguard/core/token_storage.dart';
import 'package:zguard/features/auth/auth_repository.dart';
import 'package:zguard/features/home/home_repository.dart';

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
}

class FakeHomeRepository extends HomeRepository {
  FakeHomeRepository(this.data) : super(Dio());

  final Map<String, dynamic> data;

  @override
  Future<HomeData> fetch({int? month, int? year}) async => HomeData.fromJson(data);
}
