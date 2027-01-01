import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api_client.dart';
import 'request_models.dart';

/// Endpoint pengajuan milik pegawai, inbox approval, dan notifikasi.
class RequestsRepository {
  RequestsRepository(this._dio);

  final Dio _dio;

  Future<List<EmployeeRequest>> list(RequestKind kind, {RequestStatus? status}) => guardApi(() async {
        final response = await _dio.get<Map<String, dynamic>>(
          '/${kind.path}',
          queryParameters: {'status': ?status?.name},
        );

        return _requests(response.data!);
      });

  /// Detail lewat endpoint approval agar bisa dipakai pemohon maupun approver.
  Future<EmployeeRequest> show(RequestKind kind, int id) => guardApi(() async {
        final response = await _dio.get<Map<String, dynamic>>('/approvals/${kind.apiValue}/$id');

        return EmployeeRequest.fromJson(response.data!['data'] as Map<String, dynamic>);
      });

  Future<RequestResult> create(RequestKind kind, Map<String, Object?> fields, {PickedAttachment? attachment}) =>
      guardApi(() async {
        final response = await _dio.post<Map<String, dynamic>>(
          '/${kind.path}',
          data: _form(fields, attachment),
        );

        return _result(response.data!);
      });

  /// Laravel menerima multipart hanya lewat POST, jadi PUT dikirim dengan `_method`.
  Future<RequestResult> update(RequestKind kind, int id, Map<String, Object?> fields, {PickedAttachment? attachment}) =>
      guardApi(() async {
        final response = await _dio.post<Map<String, dynamic>>(
          '/${kind.path}/$id',
          data: _form({...fields, '_method': 'PUT'}, attachment),
        );

        return _result(response.data!);
      });

  Future<RequestResult> cancel(RequestKind kind, int id) => guardApi(() async {
        final response = await _dio.post<Map<String, dynamic>>('/${kind.path}/$id/cancel');

        return _result(response.data!);
      });

  /// Permintaan barang: atasan/admin menandai barang sudah dikirim ke pos.
  Future<RequestResult> markShipped(int id, {String? note}) => guardApi(() async {
        final response = await _dio.post<Map<String, dynamic>>('/supply-requests/$id/shipped', data: {'note': ?note});

        return _result(response.data!);
      });

  /// Permintaan barang: petugas yang meminta menandai barang sudah sampai.
  Future<RequestResult> markReceived(int id) => guardApi(() async {
        final response = await _dio.post<Map<String, dynamic>>('/supply-requests/$id/received');

        return _result(response.data!);
      });

  Future<List<LeaveType>> leaveTypes() => guardApi(() async {
        final response = await _dio.get<Map<String, dynamic>>('/leave-types');

        return (response.data!['data'] as List<dynamic>)
            .map((e) => LeaveType.fromJson(e as Map<String, dynamic>))
            .toList();
      });

  Future<LeaveBalance> leaveBalance({int? year}) => guardApi(() async {
        final response = await _dio.get<Map<String, dynamic>>('/leave-balance', queryParameters: {'year': ?year});

        return LeaveBalance.fromJson(response.data!['data'] as Map<String, dynamic>);
      });

  Future<ExpenditureOptions> expenditureOptions() => guardApi(() async {
        final response = await _dio.get<Map<String, dynamic>>('/expenditure-categories');

        return ExpenditureOptions.fromJson(response.data!);
      });

  Future<List<EmployeeRequest>> approvalInbox() => guardApi(() async {
        final response = await _dio.get<Map<String, dynamic>>('/approvals');

        return _requests(response.data!);
      });

  Future<List<EmployeeRequest>> approvalHistory() => guardApi(() async {
        final response = await _dio.get<Map<String, dynamic>>('/approvals/history');

        return _requests(response.data!);
      });

  Future<RequestResult> approve(RequestKind kind, int id, {String? note}) => guardApi(() async {
        final response = await _dio.post<Map<String, dynamic>>(
          '/approvals/${kind.apiValue}/$id/approve',
          data: {'note': ?note},
        );

        return _result(response.data!);
      });

  Future<RequestResult> reject(RequestKind kind, int id, {required String note}) => guardApi(() async {
        final response = await _dio.post<Map<String, dynamic>>(
          '/approvals/${kind.apiValue}/$id/reject',
          data: {'note': note},
        );

        return _result(response.data!);
      });

  Future<NotificationPage> notifications() => guardApi(() async {
        final response = await _dio.get<Map<String, dynamic>>('/notifications');
        final data = response.data!;

        return NotificationPage(
          items: (data['data'] as List<dynamic>)
              .map((e) => AppNotification.fromJson(e as Map<String, dynamic>))
              .toList(),
          unread: (data['meta'] as Map<String, dynamic>?)?['unread'] as int? ?? 0,
        );
      });

  /// Tandai dibaca; tanpa [ids] berarti semua.
  Future<void> markNotificationsRead({List<String>? ids}) => guardApi(() async {
        await _dio.post<Map<String, dynamic>>('/notifications/read', data: {'ids': ?ids});
      });

  List<EmployeeRequest> _requests(Map<String, dynamic> data) =>
      (data['data'] as List<dynamic>).map((e) => EmployeeRequest.fromJson(e as Map<String, dynamic>)).toList();

  RequestResult _result(Map<String, dynamic> data) => RequestResult(
        data['message'] as String? ?? 'Berhasil.',
        EmployeeRequest.fromJson(data['data'] as Map<String, dynamic>),
        warning: data['warning'] as String?,
      );

  FormData _form(Map<String, Object?> fields, PickedAttachment? attachment) {
    final form = FormData();
    for (final entry in fields.entries) {
      final value = entry.value;
      if (value is List) {
        // Daftar baris (mis. barang pengeluaran) dikirim sebagai items[0][name], items[0][qty], ...
        for (final (index, row) in value.indexed) {
          if (row is Map) {
            for (final cell in row.entries) {
              form.fields.add(MapEntry('${entry.key}[$index][${cell.key}]', cell.value.toString()));
            }
          }
        }
      } else if (value != null) {
        form.fields.add(MapEntry(entry.key, value.toString()));
      }
    }
    if (attachment != null) {
      form.files.add(MapEntry('attachment', MultipartFile.fromBytes(attachment.bytes, filename: attachment.name)));
    }

    return form;
  }
}

final requestsRepositoryProvider = Provider<RequestsRepository>((ref) => RequestsRepository(ref.watch(dioProvider)));

/// Daftar pengajuan milik pegawai per jenis dan filter status (null = semua).
final myRequestsProvider = FutureProvider.autoDispose.family<List<EmployeeRequest>, (RequestKind, RequestStatus?)>(
  (ref, args) => ref.watch(requestsRepositoryProvider).list(args.$1, status: args.$2),
);

final requestDetailProvider = FutureProvider.autoDispose.family<EmployeeRequest, (RequestKind, int)>(
  (ref, args) => ref.watch(requestsRepositoryProvider).show(args.$1, args.$2),
);

final leaveTypesProvider = FutureProvider.autoDispose<List<LeaveType>>(
  (ref) => ref.watch(requestsRepositoryProvider).leaveTypes(),
);

final leaveBalanceProvider = FutureProvider.autoDispose<LeaveBalance>(
  (ref) => ref.watch(requestsRepositoryProvider).leaveBalance(),
);

final expenditureOptionsProvider = FutureProvider.autoDispose<ExpenditureOptions>(
  (ref) => ref.watch(requestsRepositoryProvider).expenditureOptions(),
);

final approvalInboxProvider = FutureProvider.autoDispose<List<EmployeeRequest>>(
  (ref) => ref.watch(requestsRepositoryProvider).approvalInbox(),
);

final approvalHistoryProvider = FutureProvider.autoDispose<List<EmployeeRequest>>(
  (ref) => ref.watch(requestsRepositoryProvider).approvalHistory(),
);

final notificationsProvider = FutureProvider.autoDispose<NotificationPage>(
  (ref) => ref.watch(requestsRepositoryProvider).notifications(),
);
