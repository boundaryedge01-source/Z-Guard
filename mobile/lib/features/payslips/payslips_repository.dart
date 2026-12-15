import 'dart:io';

import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:open_filex/open_filex.dart';
import 'package:path_provider/path_provider.dart';

import '../../core/api_client.dart';
import 'payslip_models.dart';

/// Endpoint slip gaji dan ringkasan kasbon milik pegawai yang login.
class PayslipsRepository {
  PayslipsRepository(this._dio);

  final Dio _dio;

  Future<List<Payslip>> list() => guardApi(() async {
        final response = await _dio.get<Map<String, dynamic>>('/payslips');

        return (response.data!['data'] as List<dynamic>)
            .map((e) => Payslip.fromJson(e as Map<String, dynamic>))
            .toList();
      });

  Future<Payslip> show(int id) => guardApi(() async {
        final response = await _dio.get<Map<String, dynamic>>('/payslips/$id');

        return Payslip.fromJson(response.data!['data'] as Map<String, dynamic>);
      });

  Future<LoanSummary> loanSummary() => guardApi(() async {
        final response = await _dio.get<Map<String, dynamic>>('/loans/summary');

        return LoanSummary.fromJson(response.data!['data'] as Map<String, dynamic>);
      });

  /// Unduh PDF ke folder sementara aplikasi (tidak terlihat aplikasi lain) lalu buka dengan penampil PDF.
  /// Mengembalikan pesan bila tidak ada aplikasi yang bisa membuka PDF.
  Future<String?> openPdf(Payslip payslip) => guardApi(() async {
        final directory = await getTemporaryDirectory();
        final file = File('${directory.path}/slip-gaji-${payslip.periodCode}.pdf');
        await _dio.download(
          '/payslips/${payslip.id}/pdf',
          file.path,
          options: Options(headers: {'Accept': 'application/pdf'}),
        );
        final result = await OpenFilex.open(file.path, type: 'application/pdf');

        return result.type == ResultType.done ? null : 'PDF tersimpan, tetapi tidak ada aplikasi untuk membukanya.';
      });
}

final payslipsRepositoryProvider = Provider<PayslipsRepository>((ref) => PayslipsRepository(ref.watch(dioProvider)));

final payslipsProvider = FutureProvider.autoDispose<List<Payslip>>(
  (ref) => ref.watch(payslipsRepositoryProvider).list(),
);

final payslipDetailProvider = FutureProvider.autoDispose.family<Payslip, int>(
  (ref, id) => ref.watch(payslipsRepositoryProvider).show(id),
);

final loanSummaryProvider = FutureProvider.autoDispose<LoanSummary>(
  (ref) => ref.watch(payslipsRepositoryProvider).loanSummary(),
);
