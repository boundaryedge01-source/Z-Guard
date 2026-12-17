import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api_client.dart';
import '../../core/models.dart';

/// Aset perusahaan yang sedang dipegang pegawai (HT, seragam khusus, laptop, dll.).
class HeldAsset {
  const HeldAsset({
    required this.assignmentId,
    required this.code,
    required this.name,
    this.category,
    this.serialNo,
    this.statusLabel,
    this.assignedAt,
    this.assignedBy,
    this.note,
    this.confirmedAt,
  });

  factory HeldAsset.fromJson(Map<String, dynamic> json) {
    final asset = json['asset'] as Map<String, dynamic>? ?? const {};

    return HeldAsset(
      assignmentId: json['assignment_id'] as int,
      code: asset['code'] as String? ?? '',
      name: asset['name'] as String? ?? '',
      category: asset['category'] as String?,
      serialNo: asset['serial_no'] as String?,
      statusLabel: asset['status_label'] as String?,
      assignedAt: json['assigned_at'] == null ? null : parseServerTime(json['assigned_at'] as String),
      assignedBy: json['assigned_by'] as String?,
      note: json['note'] as String?,
      confirmedAt: json['confirmed_at'] == null ? null : parseServerTime(json['confirmed_at'] as String),
    );
  }

  final int assignmentId;
  final String code;
  final String name;
  final String? category;
  final String? serialNo;
  final String? statusLabel;
  final DateTime? assignedAt;
  final String? assignedBy;
  final String? note;
  final DateTime? confirmedAt;

  bool get needsConfirmation => confirmedAt == null;
}

class AssetsRepository {
  AssetsRepository(this._dio);

  final Dio _dio;

  Future<List<HeldAsset>> mine() => guardApi(() async {
        final response = await _dio.get<Map<String, dynamic>>('/assets/mine');

        return (response.data!['data'] as List<dynamic>)
            .map((e) => HeldAsset.fromJson(e as Map<String, dynamic>))
            .toList();
      });

  /// Konfirmasi aset sudah diterima; mengembalikan pesan dari server.
  Future<String> confirm(int assignmentId) => guardApi(() async {
        final response = await _dio.post<Map<String, dynamic>>('/assets/assignments/$assignmentId/confirm');

        return response.data!['message'] as String? ?? 'Serah terima aset dikonfirmasi.';
      });
}

final assetsRepositoryProvider = Provider<AssetsRepository>((ref) => AssetsRepository(ref.watch(dioProvider)));

final myAssetsProvider = FutureProvider.autoDispose<List<HeldAsset>>(
  (ref) => ref.watch(assetsRepositoryProvider).mine(),
);
