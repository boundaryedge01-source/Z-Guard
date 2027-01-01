import 'package:flutter_test/flutter_test.dart';
import 'package:zguard/features/notifications/alerts.dart';
import 'package:zguard/features/patrol/patrol_models.dart';

Map<String, dynamic> round(int no, String status, String start, String end, {int id = 0}) => {
      'id': id == 0 ? no : id,
      'round_no': no,
      'rounds_total': 3,
      'window_start': start,
      'window_end': end,
      'status': status,
      'status_label': status,
      'scans_count': status == 'selesai' ? 4 : 1,
      'checkpoints_total': 4,
    };

void main() {
  // Server di WIB (+07:00). Shift 08.00–20.00 dibagi 3 ronde.
  final today = PatrolToday.fromJson({
    'is_checked_in': true,
    'current_round_id': 2,
    'rounds': [
      round(1, 'selesai', '2027-01-02T08:00:00+07:00', '2027-01-02T12:00:00+07:00'),
      round(2, 'berjalan', '2027-01-02T12:00:00+07:00', '2027-01-02T16:00:00+07:00'),
      round(3, 'menunggu', '2027-01-02T16:00:00+07:00', '2027-01-02T20:00:00+07:00'),
    ],
  });

  test('schedules reminders only for rounds that are still ahead', () {
    // 13.00 WIB: ronde 1 selesai, ronde 2 sedang berjalan.
    final now = DateTime.utc(2027, 1, 2, 6);
    final reminders = patrolReminders(today, now);

    expect(reminders.map((r) => r.id), [
      Alerts.patrolIdBase + 2 * 2 + 1, // ronde 2: 30 menit sebelum berakhir
      Alerts.patrolIdBase + 3 * 2, // ronde 3: awal ronde
      Alerts.patrolIdBase + 3 * 2 + 1, // ronde 3: 30 menit sebelum berakhir
    ]);
    expect(reminders[0].at, DateTime.utc(2027, 1, 2, 8, 30));
    expect(reminders[0].body, contains('selesai pukul 16:00'));
    expect(reminders[1].at, DateTime.utc(2027, 1, 2, 9));
    expect(reminders[1].body, 'Ronde 3 dari 3, 16:00–20:00. Pindai 4 titik patroli.');
  });

  test('schedules nothing before check-in or after the shift', () {
    expect(patrolReminders(PatrolToday.fromJson(const {'is_checked_in': false}), DateTime.utc(2027, 1, 2)), isEmpty);
    expect(patrolReminders(today, DateTime.utc(2027, 1, 2, 14)), isEmpty);
  });

  test('opens the related screen from push notification data', () {
    expect(Alerts.routeFor({'kind': 'report_reply', 'report_id': '12', 'report_kind': 'temuan'}), '/reports/12');
    expect(
      Alerts.routeFor({'kind': 'supply_shipped', 'request_type': 'supply_request', 'request_id': '7'}),
      '/approvals/supply_request/7',
    );
    expect(Alerts.routeFor({'kind': 'payslip_released'}), '/payslips');
    expect(Alerts.routeFor({}), '/notifications');
  });

  test('reads the current and next round', () {
    expect(today.current?.roundNo, 2);
    expect(today.next?.roundNo, 3);
    expect(today.rounds.first.status, PatrolStatus.done);
  });
}
