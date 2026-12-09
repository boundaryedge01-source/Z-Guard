import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api_client.dart';
import '../../core/models.dart';

class HomeRepository {
  HomeRepository(this._dio);

  final Dio _dio;

  Future<HomeData> fetch({int? month, int? year}) => guardApi(() async {
        final response = await _dio.get<Map<String, dynamic>>(
          '/home',
          queryParameters: {'month': ?month, 'year': ?year},
        );

        return HomeData.fromJson(response.data!);
      });
}

final homeRepositoryProvider = Provider<HomeRepository>((ref) => HomeRepository(ref.watch(dioProvider)));

/// Bulan rekap yang dipilih di beranda (null = bulan berjalan).
class SummaryMonthNotifier extends Notifier<DateTime?> {
  @override
  DateTime? build() => null;

  void set(DateTime? month) => state = month;
}

final summaryMonthProvider = NotifierProvider<SummaryMonthNotifier, DateTime?>(SummaryMonthNotifier.new);

final homeProvider = FutureProvider.autoDispose<HomeData>((ref) {
  final month = ref.watch(summaryMonthProvider);

  return ref.watch(homeRepositoryProvider).fetch(month: month?.month, year: month?.year);
});
