import 'dart:io';

import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api_client.dart';
import 'patrol_models.dart';

class PatrolScanSubmission {
  const PatrolScanSubmission({
    required this.code,
    required this.latitude,
    required this.longitude,
    required this.isMockLocation,
    required this.photoPath,
    this.note,
    this.isAnomaly = false,
  });

  final String code;
  final double latitude;
  final double longitude;
  final bool isMockLocation;
  final String photoPath;
  final String? note;
  final bool isAnomaly;
}

class PatrolScanResult {
  const PatrolScanResult(this.message, this.round);

  final String message;
  final PatrolRound round;
}

class PatrolRepository {
  PatrolRepository(this._dio);

  final Dio _dio;

  Future<PatrolToday> today() => guardApi(() async {
        final response = await _dio.get<Map<String, dynamic>>('/patrol/today');

        return PatrolToday.fromJson(response.data!);
      });

  Future<TeamPatrol> team() => guardApi(() async {
        final response = await _dio.get<Map<String, dynamic>>('/patrol/team');

        return TeamPatrol.fromJson(response.data!);
      });

  Future<PatrolRound> round(int id) => guardApi(() async {
        final response = await _dio.get<Map<String, dynamic>>('/patrol/rounds/$id');

        return PatrolRound.fromJson(response.data!['data'] as Map<String, dynamic>);
      });

  Future<PatrolCheck> check(String code) => guardApi(() async {
        final response = await _dio.post<Map<String, dynamic>>('/patrol/check', data: {'code': code});

        return PatrolCheck.fromJson(response.data!);
      });

  Future<PatrolScanResult> scan(PatrolScanSubmission submission) => guardApi(() async {
        final form = FormData.fromMap({
          'code': submission.code,
          'latitude': submission.latitude.toString(),
          'longitude': submission.longitude.toString(),
          'is_mock_location': submission.isMockLocation ? '1' : '0',
          'is_anomaly': submission.isAnomaly ? '1' : '0',
          'note': ?submission.note,
          'device_info': '${Platform.operatingSystem} ${Platform.operatingSystemVersion}',
          'photo': await MultipartFile.fromFile(submission.photoPath, filename: 'patroli.jpg'),
        });
        final response = await _dio.post<Map<String, dynamic>>('/patrol/scan', data: form);
        final data = response.data!;

        return PatrolScanResult(
          data['message'] as String? ?? 'Titik patroli tercatat.',
          PatrolRound.fromJson(data['data'] as Map<String, dynamic>),
        );
      });
}

final patrolRepositoryProvider = Provider<PatrolRepository>((ref) => PatrolRepository(ref.watch(dioProvider)));

final patrolTodayProvider = FutureProvider.autoDispose<PatrolToday>((ref) => ref.watch(patrolRepositoryProvider).today());

final teamPatrolProvider = FutureProvider.autoDispose<TeamPatrol>((ref) => ref.watch(patrolRepositoryProvider).team());

final patrolRoundProvider =
    FutureProvider.autoDispose.family<PatrolRound, int>((ref, id) => ref.watch(patrolRepositoryProvider).round(id));
