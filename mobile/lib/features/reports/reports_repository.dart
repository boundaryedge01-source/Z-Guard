import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api_client.dart';
import '../requests/request_models.dart';
import 'report_models.dart';

class ReportResult {
  const ReportResult(this.message, this.report);

  final String message;
  final PostReport report;
}

/// Filter daftar laporan: jenis (null = semua) dan status.
typedef ReportFilter = ({ReportKind? kind, bool openOnly});

class ReportsRepository {
  ReportsRepository(this._dio);

  final Dio _dio;

  Future<List<PostReport>> list(ReportFilter filter) => guardApi(() async {
        final response = await _dio.get<Map<String, dynamic>>('/reports', queryParameters: {
          'kind': ?filter.kind?.value,
          if (filter.openOnly) 'status': 'open',
        });

        return (response.data!['data'] as List<dynamic>)
            .map((e) => PostReport.fromJson(e as Map<String, dynamic>))
            .toList();
      });

  Future<PostReport> show(int id) => guardApi(() async {
        final response = await _dio.get<Map<String, dynamic>>('/reports/$id');

        return PostReport.fromJson(response.data!['data'] as Map<String, dynamic>);
      });

  Future<ReportResult> create({
    required ReportKind kind,
    required ReportAudience audience,
    required String title,
    required String body,
    PickedAttachment? photo,
  }) =>
      guardApi(() async {
        final form = FormData.fromMap({
          'kind': kind.value,
          'audience': audience.value,
          'title': title,
          'body': body,
          if (photo != null) 'photo': MultipartFile.fromBytes(photo.bytes, filename: photo.name),
        });
        final response = await _dio.post<Map<String, dynamic>>('/reports', data: form);

        return _result(response.data!);
      });

  Future<ReportResult> reply(int id, {required String body, PickedAttachment? photo}) => guardApi(() async {
        final form = FormData.fromMap({
          'body': body,
          if (photo != null) 'photo': MultipartFile.fromBytes(photo.bytes, filename: photo.name),
        });
        final response = await _dio.post<Map<String, dynamic>>('/reports/$id/replies', data: form);

        return _result(response.data!);
      });

  Future<ReportResult> close(int id, {String? note}) => guardApi(() async {
        final response = await _dio.post<Map<String, dynamic>>('/reports/$id/close', data: {'note': ?note});

        return _result(response.data!);
      });

  ReportResult _result(Map<String, dynamic> data) => ReportResult(
        data['message'] as String? ?? 'Berhasil.',
        PostReport.fromJson(data['data'] as Map<String, dynamic>),
      );
}

final reportsRepositoryProvider = Provider<ReportsRepository>((ref) => ReportsRepository(ref.watch(dioProvider)));

final reportsProvider = FutureProvider.autoDispose.family<List<PostReport>, ReportFilter>(
  (ref, filter) => ref.watch(reportsRepositoryProvider).list(filter),
);

final reportDetailProvider =
    FutureProvider.autoDispose.family<PostReport, int>((ref, id) => ref.watch(reportsRepositoryProvider).show(id));
