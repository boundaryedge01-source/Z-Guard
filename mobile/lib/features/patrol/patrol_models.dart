/// Model patroli dari API v1: ronde per shift, titik, dan hasil pindai.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/models.dart';
import '../../core/theme.dart';

enum PatrolStatus {
  waiting('menunggu', 'Belum mulai'),
  running('berjalan', 'Berjalan'),
  done('selesai', 'Selesai'),
  partial('sebagian', 'Sebagian'),
  missed('terlewat', 'Terlewat');

  const PatrolStatus(this.value, this.label);

  final String value;
  final String label;

  static PatrolStatus parse(String? value) =>
      PatrolStatus.values.firstWhere((s) => s.value == value, orElse: () => PatrolStatus.waiting);

  Color get color => switch (this) {
        PatrolStatus.waiting => ZColors.muted,
        PatrolStatus.running => ZColors.primary,
        PatrolStatus.done => ZColors.success,
        PatrolStatus.partial => ZColors.warning,
        PatrolStatus.missed => ZColors.danger,
      };
}

class PatrolScanInfo {
  const PatrolScanInfo({required this.id, required this.scannedAt, this.note, this.isAnomaly = false, this.photoUrl, this.distanceM});

  factory PatrolScanInfo.fromJson(Map<String, dynamic> json) => PatrolScanInfo(
        id: json['id'] as int,
        scannedAt: parseServerTime(json['scanned_at'] as String),
        note: json['note'] as String?,
        isAnomaly: json['is_anomaly'] as bool? ?? false,
        photoUrl: json['photo_url'] as String?,
        distanceM: json['distance_m'] as int?,
      );

  final int id;
  final DateTime scannedAt;
  final String? note;
  final bool isAnomaly;
  final String? photoUrl;
  final int? distanceM;
}

class PatrolPoint {
  const PatrolPoint({required this.id, required this.name, this.scan});

  factory PatrolPoint.fromJson(Map<String, dynamic> json) => PatrolPoint(
        id: json['id'] as int,
        name: json['name'] as String? ?? '-',
        scan: json['scan'] == null ? null : PatrolScanInfo.fromJson(json['scan'] as Map<String, dynamic>),
      );

  final int id;
  final String name;
  final PatrolScanInfo? scan;

  bool get isScanned => scan != null;
}

class PatrolRound {
  const PatrolRound({
    required this.id,
    required this.roundNo,
    required this.roundsTotal,
    required this.windowStart,
    required this.windowEnd,
    required this.startsAt,
    required this.endsAt,
    required this.status,
    required this.statusLabel,
    required this.scansCount,
    required this.checkpointsTotal,
    required this.points,
    this.hasAnomaly = false,
    this.employeeName,
    this.area,
    this.shift,
  });

  factory PatrolRound.fromJson(Map<String, dynamic> json) {
    final start = json['window_start'] as String;
    final end = json['window_end'] as String;

    return PatrolRound(
      id: json['id'] as int,
      roundNo: json['round_no'] as int? ?? 1,
      roundsTotal: json['rounds_total'] as int? ?? 1,
      windowStart: parseServerTime(start),
      windowEnd: parseServerTime(end),
      startsAt: DateTime.parse(start),
      endsAt: DateTime.parse(end),
      status: PatrolStatus.parse(json['status'] as String?),
      statusLabel: json['status_label'] as String? ?? '',
      scansCount: json['scans_count'] as int? ?? 0,
      checkpointsTotal: json['checkpoints_total'] as int? ?? 0,
      hasAnomaly: json['has_anomaly'] as bool? ?? false,
      employeeName: (json['employee'] as Map?)?['name'] as String?,
      area: json['area'] as String?,
      shift: json['shift'] as String?,
      points: (json['checkpoints'] as List<dynamic>? ?? [])
          .map((e) => PatrolPoint.fromJson(e as Map<String, dynamic>))
          .toList(),
    );
  }

  final int id;
  final int roundNo;
  final int roundsTotal;

  /// Jam dinding server (WIB) untuk ditampilkan.
  final DateTime windowStart;
  final DateTime windowEnd;

  /// Waktu sebenarnya (UTC) untuk menjadwalkan pengingat di HP.
  final DateTime startsAt;
  final DateTime endsAt;

  final PatrolStatus status;
  final String statusLabel;
  final int scansCount;
  final int checkpointsTotal;
  final bool hasAnomaly;
  final String? employeeName;
  final String? area;
  final String? shift;
  final List<PatrolPoint> points;

  int get remaining => (checkpointsTotal - scansCount).clamp(0, checkpointsTotal);
}

class PatrolToday {
  const PatrolToday({required this.isCheckedIn, required this.rounds, this.message, this.area, this.currentRoundId});

  factory PatrolToday.fromJson(Map<String, dynamic> json) => PatrolToday(
        isCheckedIn: json['is_checked_in'] as bool? ?? false,
        message: json['message'] as String?,
        area: json['area'] as String?,
        currentRoundId: json['current_round_id'] as int?,
        rounds: (json['rounds'] as List<dynamic>? ?? [])
            .map((e) => PatrolRound.fromJson(e as Map<String, dynamic>))
            .toList(),
      );

  final bool isCheckedIn;
  final String? message;
  final String? area;
  final int? currentRoundId;
  final List<PatrolRound> rounds;

  PatrolRound? get current => rounds.where((r) => r.id == currentRoundId).firstOrNull;

  /// Ronde berikutnya yang belum mulai.
  PatrolRound? get next => rounds.where((r) => r.status == PatrolStatus.waiting).firstOrNull;
}

class TeamPatrol {
  const TeamPatrol({required this.teamSize, required this.rounds});

  factory TeamPatrol.fromJson(Map<String, dynamic> json) => TeamPatrol(
        teamSize: json['team_size'] as int? ?? 0,
        rounds: (json['rounds'] as List<dynamic>? ?? [])
            .map((e) => PatrolRound.fromJson(e as Map<String, dynamic>))
            .toList(),
      );

  final int teamSize;
  final List<PatrolRound> rounds;
}

/// Hasil periksa QR sebelum foto: titik mana, ronde ke berapa.
class PatrolCheck {
  const PatrolCheck({
    required this.checkpointName,
    required this.roundNo,
    required this.roundsTotal,
    required this.scansCount,
    required this.checkpointsTotal,
    required this.windowEnd,
    this.area,
  });

  factory PatrolCheck.fromJson(Map<String, dynamic> json) {
    final checkpoint = json['checkpoint'] as Map<String, dynamic>;
    final round = json['round'] as Map<String, dynamic>;

    return PatrolCheck(
      checkpointName: checkpoint['name'] as String? ?? '-',
      area: checkpoint['area'] as String?,
      roundNo: round['round_no'] as int? ?? 1,
      roundsTotal: round['rounds_total'] as int? ?? 1,
      scansCount: round['scans_count'] as int? ?? 0,
      checkpointsTotal: round['checkpoints_total'] as int? ?? 0,
      windowEnd: parseServerTime(round['window_end'] as String),
    );
  }

  final String checkpointName;
  final String? area;
  final int roundNo;
  final int roundsTotal;
  final int scansCount;
  final int checkpointsTotal;
  final DateTime windowEnd;
}
