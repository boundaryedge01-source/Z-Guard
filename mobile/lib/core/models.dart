/// Model data dari API v1 ALTERA.
library;

DateTime? _date(Object? value) => value == null ? null : parseServerTime(value as String);

final _offsetPattern = RegExp(r'([+-])(\d{2}):?(\d{2})$');

/// Waktu server ditampilkan apa adanya (jam dinding zona server, mis. WIB),
/// bukan dikonversi ke zona HP, agar jadwal shift sama untuk semua cabang.
DateTime parseServerTime(String value) {
  final utc = DateTime.parse(value).toUtc();
  final match = _offsetPattern.firstMatch(value);
  if (match == null) {
    return utc;
  }
  final sign = match.group(1) == '-' ? -1 : 1;
  final offset = Duration(hours: int.parse(match.group(2)!), minutes: int.parse(match.group(3)!));

  return utc.add(offset * sign);
}

class Shift {
  const Shift({
    required this.id,
    required this.name,
    required this.startTime,
    required this.endTime,
    required this.label,
    required this.crossesMidnight,
    required this.lateToleranceMinutes,
  });

  factory Shift.fromJson(Map<String, dynamic> json) => Shift(
        id: json['id'] as int,
        name: json['name'] as String,
        startTime: json['start_time'] as String,
        endTime: json['end_time'] as String,
        label: json['label'] as String,
        crossesMidnight: json['crosses_midnight'] as bool? ?? false,
        lateToleranceMinutes: json['late_tolerance_minutes'] as int? ?? 0,
      );

  final int id;
  final String name;
  final String startTime;
  final String endTime;
  final String label;
  final bool crossesMidnight;
  final int lateToleranceMinutes;

  String get hours => '$startTime - $endTime';
}

class AreaInfo {
  const AreaInfo({
    required this.id,
    required this.name,
    this.address,
    this.latitude,
    this.longitude,
    this.radiusM,
  });

  factory AreaInfo.fromJson(Map<String, dynamic> json) => AreaInfo(
        id: json['id'] as int,
        name: json['name'] as String,
        address: json['address'] as String?,
        latitude: (json['latitude'] as num?)?.toDouble(),
        longitude: (json['longitude'] as num?)?.toDouble(),
        radiusM: json['radius_m'] as int?,
      );

  final int id;
  final String name;
  final String? address;
  final double? latitude;
  final double? longitude;
  final int? radiusM;

  bool get hasLocation => latitude != null && longitude != null;
}

enum AttendanceStatus {
  hadir('Hadir'),
  terlambat('Terlambat'),
  izin('Izin'),
  sakit('Sakit'),
  cuti('Cuti'),
  alpa('Alpa'),
  libur('Libur');

  const AttendanceStatus(this.label);

  final String label;

  static AttendanceStatus parse(String? value) =>
      AttendanceStatus.values.firstWhere((s) => s.name == value, orElse: () => AttendanceStatus.hadir);
}

class Attendance {
  const Attendance({
    required this.id,
    required this.workDate,
    required this.status,
    required this.statusLabel,
    this.shift,
    this.area,
    this.scheduledStart,
    this.scheduledEnd,
    this.checkInAt,
    this.checkOutAt,
    this.checkInPhotoUrl,
    this.checkOutPhotoUrl,
    this.checkInDistanceM,
    this.checkOutDistanceM,
    this.lateMinutes = 0,
    this.earlyLeaveMinutes,
    this.note,
  });

  factory Attendance.fromJson(Map<String, dynamic> json) => Attendance(
        id: json['id'] as int,
        workDate: DateTime.parse(json['work_date'] as String),
        status: AttendanceStatus.parse(json['status'] as String?),
        statusLabel: json['status_label'] as String? ?? '',
        shift: json['shift'] == null ? null : Shift.fromJson(json['shift'] as Map<String, dynamic>),
        area: json['area'] == null ? null : AreaInfo.fromJson(json['area'] as Map<String, dynamic>),
        scheduledStart: _date(json['scheduled_start']),
        scheduledEnd: _date(json['scheduled_end']),
        checkInAt: _date(json['check_in_at']),
        checkOutAt: _date(json['check_out_at']),
        checkInPhotoUrl: json['check_in_photo_url'] as String?,
        checkOutPhotoUrl: json['check_out_photo_url'] as String?,
        checkInDistanceM: json['check_in_distance_m'] as int?,
        checkOutDistanceM: json['check_out_distance_m'] as int?,
        lateMinutes: json['late_minutes'] as int? ?? 0,
        earlyLeaveMinutes: json['early_leave_minutes'] as int?,
        note: json['note'] as String?,
      );

  final int id;
  final DateTime workDate;
  final AttendanceStatus status;
  final String statusLabel;
  final Shift? shift;
  final AreaInfo? area;
  final DateTime? scheduledStart;
  final DateTime? scheduledEnd;
  final DateTime? checkInAt;
  final DateTime? checkOutAt;
  final String? checkInPhotoUrl;
  final String? checkOutPhotoUrl;
  final int? checkInDistanceM;
  final int? checkOutDistanceM;
  final int lateMinutes;
  final int? earlyLeaveMinutes;
  final String? note;

  bool get isOpen => checkInAt != null && checkOutAt == null;
}

class EmployeeProfile {
  const EmployeeProfile({
    required this.id,
    required this.nip,
    required this.name,
    required this.callName,
    this.photoUrl,
    this.position,
    this.department,
    this.branch,
    this.area,
    this.employmentStatus,
    this.joinDate,
    this.contractEnd,
    this.phone,
    this.supervisorName,
    this.supervisorPhone,
    this.modules,
  });

  factory EmployeeProfile.fromJson(Map<String, dynamic> json) {
    final supervisor = json['supervisor'] as Map<String, dynamic>?;

    return EmployeeProfile(
      id: json['id'] as int,
      nip: json['nip'] as String,
      name: json['name'] as String,
      callName: json['call_name'] as String? ?? json['name'] as String,
      photoUrl: json['photo_url'] as String?,
      position: json['position'] as String?,
      department: json['department'] as String?,
      branch: json['branch'] as String?,
      area: json['area'] == null ? null : AreaInfo.fromJson(json['area'] as Map<String, dynamic>),
      employmentStatus: json['employment_status'] as String?,
      joinDate: json['join_date'] == null ? null : DateTime.parse(json['join_date'] as String),
      contractEnd: json['contract_end'] == null ? null : DateTime.parse(json['contract_end'] as String),
      phone: json['phone'] as String?,
      supervisorName: supervisor?['name'] as String?,
      supervisorPhone: supervisor?['phone'] as String?,
      modules: (json['modules'] as List<dynamic>?)?.map((e) => e.toString()).toSet(),
    );
  }

  final int id;
  final String nip;
  final String name;
  final String callName;
  final String? photoUrl;
  final String? position;
  final String? department;
  final String? branch;
  final AreaInfo? area;
  final String? employmentStatus;
  final DateTime? joinDate;
  final DateTime? contractEnd;
  final String? phone;
  final String? supervisorName;
  final String? supervisorPhone;

  /// Modul opsional yang aktif; null = server lama, semua dianggap aktif.
  final Set<String>? modules;

  bool hasModule(String module) => modules?.contains(module) ?? true;
}

class MonthSummary {
  const MonthSummary({
    required this.month,
    required this.year,
    required this.hadir,
    required this.izin,
    required this.sakit,
    required this.terlambat,
  });

  factory MonthSummary.fromJson(Map<String, dynamic> json) => MonthSummary(
        month: json['month'] as int,
        year: json['year'] as int,
        hadir: json['hadir'] as int? ?? 0,
        izin: json['izin'] as int? ?? 0,
        sakit: json['sakit'] as int? ?? 0,
        terlambat: json['terlambat'] as int? ?? 0,
      );

  final int month;
  final int year;
  final int hadir;
  final int izin;
  final int sakit;
  final int terlambat;
}

class HomeData {
  const HomeData({
    required this.greeting,
    required this.callName,
    required this.serverTime,
    required this.canCheckIn,
    required this.canCheckOut,
    required this.summary,
    required this.lastWeek,
    this.currentAttendance,
    this.pendingApprovals = 0,
    this.isApprover = false,
    this.unreadNotifications = 0,
    this.modules,
    this.hasTeam = false,
    this.openFindings = 0,
  });

  factory HomeData.fromJson(Map<String, dynamic> json) => HomeData(
        greeting: json['greeting'] as String,
        callName: json['call_name'] as String,
        serverTime: parseServerTime(json['server_time'] as String),
        currentAttendance: json['current_attendance'] == null
            ? null
            : Attendance.fromJson(json['current_attendance'] as Map<String, dynamic>),
        canCheckIn: json['can_check_in'] as bool? ?? false,
        canCheckOut: json['can_check_out'] as bool? ?? false,
        summary: MonthSummary.fromJson(json['summary'] as Map<String, dynamic>),
        lastWeek: (json['last_week'] as List<dynamic>? ?? [])
            .map((e) => Attendance.fromJson(e as Map<String, dynamic>))
            .toList(),
        pendingApprovals: json['pending_approvals'] as int? ?? 0,
        isApprover: json['is_approver'] as bool? ?? false,
        unreadNotifications: json['unread_notifications'] as int? ?? 0,
        modules: (json['modules'] as List<dynamic>?)?.map((e) => e.toString()).toSet(),
        hasTeam: json['has_team'] as bool? ?? false,
        openFindings: json['open_findings'] as int? ?? 0,
      );

  final String greeting;
  final String callName;
  final DateTime serverTime;
  final Attendance? currentAttendance;
  final bool canCheckIn;
  final bool canCheckOut;
  final MonthSummary summary;
  final List<Attendance> lastWeek;

  /// Pengajuan yang menunggu keputusan user ini.
  final int pendingApprovals;

  /// User punya tim atau peran approver, sehingga menu Approval ditampilkan.
  final bool isApprover;
  final int unreadNotifications;

  /// Modul opsional yang aktif (payroll, finance, assets, resignation). Null = server lama, semua dianggap aktif.
  final Set<String>? modules;

  /// Punya anak buah (atasan/Danru): menu Patroli Tim ditampilkan.
  final bool hasTeam;

  /// Temuan yang belum ditutup dan terlihat oleh user ini.
  final int openFindings;

  bool hasModule(String module) => modules?.contains(module) ?? true;
}

class TodayShifts {
  const TodayShifts({required this.shifts, this.suggestedShiftId});

  factory TodayShifts.fromJson(Map<String, dynamic> json) => TodayShifts(
        shifts: (json['data'] as List<dynamic>).map((e) => Shift.fromJson(e as Map<String, dynamic>)).toList(),
        suggestedShiftId: json['suggested_shift_id'] as int?,
      );

  final List<Shift> shifts;
  final int? suggestedShiftId;
}
