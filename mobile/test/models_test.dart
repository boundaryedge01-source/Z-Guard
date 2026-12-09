import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:zguard/core/api_client.dart';
import 'package:zguard/core/branding.dart';
import 'package:zguard/core/format.dart';
import 'package:zguard/core/models.dart';
import 'package:zguard/core/theme.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'fakes.dart';
import 'fixtures/api_fixtures.dart';

void main() {
  setUpAll(() => initializeDateFormatting('id_ID'));

  group('parseServerTime', () {
    test('keeps the server wall clock regardless of the phone time zone', () {
      final time = parseServerTime('2026-12-10T01:38:01+07:00');

      expect(time.day, 10);
      expect(time.hour, 1);
      expect(time.minute, 38);
    });

    test('handles negative offsets and UTC', () {
      expect(parseServerTime('2026-01-01T10:00:00-03:30').hour, 10);
      expect(parseServerTime('2026-01-01T10:00:00Z').hour, 10);
    });
  });

  test('parses a night shift check-in response', () {
    final attendance = Attendance.fromJson(checkInResponse['data']! as Map<String, dynamic>);

    expect(attendance.workDate, DateTime(2026, 12, 9));
    expect(attendance.status, AttendanceStatus.terlambat);
    expect(attendance.shift!.crossesMidnight, isTrue);
    expect(attendance.shift!.hours, '20:00 - 08:00');
    expect(Fmt.time(attendance.checkInAt), '01.38');
    expect(attendance.lateMinutes, 338);
    expect(attendance.isOpen, isTrue);
    expect(attendance.area!.name, 'Head Office');
  });

  test('parses the home payload', () {
    final home = HomeData.fromJson(homeResponse(checkedIn: true));

    expect(home.greeting, 'Selamat Pagi');
    expect(home.canCheckOut, isTrue);
    expect(home.currentAttendance!.id, 87);
    expect(home.summary.hadir, 7);
    expect(home.lastWeek.single.status, AttendanceStatus.hadir);
  });

  test('parses the employee profile with area radius', () {
    final profile = EmployeeProfile.fromJson(profileJson);

    expect(profile.callName, 'Udin');
    expect(profile.area!.radiusM, 100);
    expect(profile.area!.hasLocation, isTrue);
    expect(profile.supervisorName, 'Budi Santoso');
    expect(profile.contractEnd, DateTime(2027, 12, 31));
  });

  group('ApiException.fromDio', () {
    DioException errorWith(int status, Map<String, dynamic> body) => DioException(
          requestOptions: RequestOptions(path: '/attendances/check-in'),
          response: Response(requestOptions: RequestOptions(), statusCode: status, data: body),
        );

    test('uses the server message and reason for rejected attendance', () {
      final exception = ApiException.fromDio(errorWith(422, {
        'message': 'Anda berada di luar radius area Head Office (1674 m dari titik, maksimal 100 m).',
        'reason': 'outside_radius',
        'distance_m': 1674,
      }));

      expect(exception.reason, 'outside_radius');
      expect(exception.message, contains('1674 m'));
      expect(exception.data['distance_m'], 1674);
    });

    test('prefers the first validation error', () {
      final exception = ApiException.fromDio(errorWith(422, {
        'message': 'The given data was invalid.',
        'errors': {
          'nip': ['NIP atau password salah.'],
        },
      }));

      expect(exception.message, 'NIP atau password salah.');
    });

    test('explains network failures in Indonesian', () {
      final exception = ApiException.fromDio(DioException(
        requestOptions: RequestOptions(path: '/home'),
        type: DioExceptionType.connectionError,
      ));

      expect(exception.reason, 'network');
      expect(exception.message, contains('Tidak dapat terhubung'));
    });

    test('flags expired sessions', () {
      final exception = ApiException.fromDio(errorWith(401, {'message': 'Unauthenticated.'}));

      expect(exception.isUnauthorized, isTrue);
      expect(exception.message, contains('Sesi Anda berakhir'));
    });
  });

  test('formats durations and distances', () {
    expect(Fmt.minutes(45), '45 menit');
    expect(Fmt.minutes(338), '5 jam 38 menit');
    expect(Fmt.distance(1674), '1.7 km');
    expect(Fmt.distance(87.4), '87 m');
  });

  test('parses the white-label primary color and falls back on invalid values', () {
    expect(parseHexColor('#B91C1C'), const Color(0xFFB91C1C));
    expect(parseHexColor('B91C1C'), const Color(0xFFB91C1C));
    expect(parseHexColor('merah'), const Color(0xFF4F46E5));
  });

  test('parses branding from the API', () {
    final branding = Branding.fromJson({
      'company_name': 'PT Acme Security',
      'brand_name': 'Acme Guard',
      'primary_color': '#B91C1C',
      'logo_url': null,
    });

    expect(branding.brandName, 'Acme Guard');
    expect(branding.logoUrl, isNull);
  });
}
