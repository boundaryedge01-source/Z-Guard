import 'dart:io';

import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api_client.dart';
import '../../core/models.dart';

enum AttendanceType {
  checkIn('in', 'Absen Masuk', 'attendances/check-in'),
  checkOut('out', 'Absen Pulang', 'attendances/check-out');

  const AttendanceType(this.code, this.label, this.path);

  final String code;
  final String label;
  final String path;
}

class AttendanceSubmission {
  const AttendanceSubmission({
    required this.type,
    required this.latitude,
    required this.longitude,
    required this.isMockLocation,
    required this.photoPath,
    this.shiftId,
  });

  final AttendanceType type;
  final double latitude;
  final double longitude;
  final bool isMockLocation;
  final String photoPath;
  final int? shiftId;
}

class AttendanceResult {
  const AttendanceResult(this.message, this.attendance);

  final String message;
  final Attendance attendance;
}

class AttendanceRepository {
  AttendanceRepository(this._dio);

  final Dio _dio;

  Future<TodayShifts> todayShifts() => guardApi(() async {
        final response = await _dio.get<Map<String, dynamic>>('/shifts/today');

        return TodayShifts.fromJson(response.data!);
      });

  Future<AttendanceResult> submit(AttendanceSubmission submission) => guardApi(() async {
        final form = FormData.fromMap({
          'shift_id': ?submission.shiftId,
          'latitude': submission.latitude.toString(),
          'longitude': submission.longitude.toString(),
          'is_mock_location': submission.isMockLocation ? '1' : '0',
          'device_info': '${Platform.operatingSystem} ${Platform.operatingSystemVersion}',
          'photo': await MultipartFile.fromFile(submission.photoPath, filename: 'selfie.jpg'),
        });
        final response = await _dio.post<Map<String, dynamic>>('/${submission.type.path}', data: form);
        final data = response.data!;

        return AttendanceResult(
          data['message'] as String? ?? '${submission.type.label} berhasil.',
          Attendance.fromJson(data['data'] as Map<String, dynamic>),
        );
      });

  Future<List<Attendance>> history({required DateTime from, required DateTime to}) => guardApi(() async {
        final response = await _dio.get<Map<String, dynamic>>('/attendances', queryParameters: {
          'from': _date(from),
          'to': _date(to),
        });

        return (response.data!['data'] as List<dynamic>)
            .map((e) => Attendance.fromJson(e as Map<String, dynamic>))
            .toList();
      });

  String _date(DateTime value) =>
      '${value.year.toString().padLeft(4, '0')}-${value.month.toString().padLeft(2, '0')}-${value.day.toString().padLeft(2, '0')}';
}

final attendanceRepositoryProvider =
    Provider<AttendanceRepository>((ref) => AttendanceRepository(ref.watch(dioProvider)));
