/// Model pengajuan (izin/cuti, lembur, resign, koreksi absensi, kasbon) dan notifikasi dari API v1.
library;

import 'dart:typed_data';

import '../../core/models.dart';

/// Jenis pengajuan; [apiValue] dipakai di URL approval, [path] untuk endpoint milik pegawai.
enum RequestKind {
  leave('leave', 'leave-requests', 'Izin & Cuti', 'Ajukan izin / cuti'),
  overtime('overtime', 'overtime-requests', 'Lembur', 'Ajukan lembur'),
  resignation('resignation', 'resignations', 'Resign', 'Ajukan resign'),
  attendanceCorrection('attendance_correction', 'attendance-corrections', 'Koreksi Absensi', 'Ajukan koreksi absensi'),
  loan('loan', 'loan-requests', 'Kasbon', 'Ajukan kasbon');

  const RequestKind(this.apiValue, this.path, this.label, this.createLabel);

  final String apiValue;
  final String path;
  final String label;
  final String createLabel;

  static RequestKind parse(String? value) =>
      RequestKind.values.firstWhere((k) => k.apiValue == value || k.path == value, orElse: () => RequestKind.leave);
}

enum RequestStatus {
  pending('Menunggu'),
  approved('Disetujui'),
  rejected('Ditolak'),
  cancelled('Dibatalkan');

  const RequestStatus(this.label);

  final String label;

  static RequestStatus parse(String? value) =>
      RequestStatus.values.firstWhere((s) => s.name == value, orElse: () => RequestStatus.pending);
}

class ApprovalStepInfo {
  const ApprovalStepInfo({
    required this.sequence,
    required this.label,
    required this.status,
    required this.statusLabel,
    this.actedBy,
    this.isOverride = false,
    this.note,
    this.actedAt,
  });

  factory ApprovalStepInfo.fromJson(Map<String, dynamic> json) => ApprovalStepInfo(
        sequence: json['sequence'] as int,
        label: json['label'] as String? ?? '',
        status: json['status'] as String? ?? 'waiting',
        statusLabel: json['status_label'] as String? ?? '',
        actedBy: json['acted_by'] as String?,
        isOverride: json['is_override'] as bool? ?? false,
        note: json['note'] as String?,
        actedAt: json['acted_at'] == null ? null : parseServerTime(json['acted_at'] as String),
      );

  final int sequence;
  final String label;

  /// waiting, pending, approved, rejected, skipped, cancelled.
  final String status;
  final String statusLabel;
  final String? actedBy;
  final bool isOverride;
  final String? note;
  final DateTime? actedAt;
}

class RequestEmployee {
  const RequestEmployee({required this.name, this.nip, this.position, this.department});

  factory RequestEmployee.fromJson(Map<String, dynamic> json) => RequestEmployee(
        name: json['name'] as String? ?? '-',
        nip: json['nip'] as String?,
        position: json['position'] as String?,
        department: json['department'] as String?,
      );

  final String name;
  final String? nip;
  final String? position;
  final String? department;
}

/// Satu pengajuan dalam bentuk umum; isi khusus jenis ada di [details].
class EmployeeRequest {
  const EmployeeRequest({
    required this.id,
    required this.kind,
    required this.typeLabel,
    required this.status,
    required this.statusLabel,
    required this.summary,
    required this.reason,
    required this.employee,
    required this.details,
    required this.steps,
    this.attachmentUrl,
    this.canEdit = false,
    this.canCancel = false,
    this.canApprove = false,
    this.submittedAt,
    this.decidedAt,
  });

  factory EmployeeRequest.fromJson(Map<String, dynamic> json) => EmployeeRequest(
        id: json['id'] as int,
        kind: RequestKind.parse(json['type'] as String?),
        typeLabel: json['type_label'] as String? ?? '',
        status: RequestStatus.parse(json['status'] as String?),
        statusLabel: json['status_label'] as String? ?? '',
        summary: json['summary'] as String? ?? '',
        reason: json['reason'] as String? ?? '',
        employee: RequestEmployee.fromJson(json['employee'] as Map<String, dynamic>? ?? const {}),
        details: json['details'] is Map ? Map<String, dynamic>.from(json['details'] as Map) : const {},
        steps: (json['steps'] as List<dynamic>? ?? [])
            .map((e) => ApprovalStepInfo.fromJson(e as Map<String, dynamic>))
            .toList(),
        attachmentUrl: json['attachment_url'] as String?,
        canEdit: json['can_edit'] as bool? ?? false,
        canCancel: json['can_cancel'] as bool? ?? false,
        canApprove: json['can_approve'] as bool? ?? false,
        submittedAt: json['submitted_at'] == null ? null : parseServerTime(json['submitted_at'] as String),
        decidedAt: json['decided_at'] == null ? null : parseServerTime(json['decided_at'] as String),
      );

  final int id;
  final RequestKind kind;
  final String typeLabel;
  final RequestStatus status;
  final String statusLabel;
  final String summary;
  final String reason;
  final RequestEmployee employee;
  final Map<String, dynamic> details;
  final List<ApprovalStepInfo> steps;
  final String? attachmentUrl;
  final bool canEdit;
  final bool canCancel;
  final bool canApprove;
  final DateTime? submittedAt;
  final DateTime? decidedAt;

  /// Tahap yang sedang menunggu keputusan, bila masih berjalan.
  ApprovalStepInfo? get currentStep => steps.where((s) => s.status == 'pending').firstOrNull;

  String? detail(String key) => details[key]?.toString();

  DateTime? detailDate(String key) => details[key] == null ? null : DateTime.parse(details[key] as String);

  /// Nama jenis izin (khusus izin/cuti), mis. "Cuti tahunan".
  String? get leaveTypeName => (details['leave_type'] as Map?)?['name'] as String?;

  int? get leaveTypeId => (details['leave_type'] as Map?)?['id'] as int?;

  bool get deductsSalary => (details['leave_type'] as Map?)?['deducts_salary'] as bool? ?? false;

  /// Jadwal cicilan kasbon yang sudah disetujui.
  List<LoanInstallmentInfo> get installments => (details['installments'] as List<dynamic>? ?? [])
      .map((e) => LoanInstallmentInfo.fromJson(e as Map<String, dynamic>))
      .toList();
}

class LoanInstallmentInfo {
  const LoanInstallmentInfo({required this.sequence, required this.period, required this.amount, required this.paid});

  factory LoanInstallmentInfo.fromJson(Map<String, dynamic> json) => LoanInstallmentInfo(
        sequence: json['sequence'] as int? ?? 0,
        period: json['period'] as String? ?? '',
        amount: json['amount'] as int? ?? 0,
        paid: json['paid'] as bool? ?? false,
      );

  final int sequence;

  /// Periode potong gaji, mis. "2027-02".
  final String period;
  final int amount;
  final bool paid;
}

class LeaveType {
  const LeaveType({
    required this.id,
    required this.code,
    required this.name,
    this.deductsSalary = false,
    this.requiresAttachment = false,
    this.usesLeaveBalance = false,
    this.quotaDays,
  });

  factory LeaveType.fromJson(Map<String, dynamic> json) => LeaveType(
        id: json['id'] as int,
        code: json['code'] as String? ?? '',
        name: json['name'] as String,
        deductsSalary: json['deducts_salary'] as bool? ?? false,
        requiresAttachment: json['requires_attachment'] as bool? ?? false,
        usesLeaveBalance: json['uses_leave_balance'] as bool? ?? false,
        quotaDays: json['quota_days'] as int?,
      );

  final int id;
  final String code;
  final String name;
  final bool deductsSalary;
  final bool requiresAttachment;
  final bool usesLeaveBalance;
  final int? quotaDays;
}

class LeaveBalance {
  const LeaveBalance({
    required this.year,
    required this.entitlement,
    required this.adjustment,
    required this.used,
    required this.pending,
    required this.remaining,
    this.eligibleFrom,
  });

  factory LeaveBalance.fromJson(Map<String, dynamic> json) => LeaveBalance(
        year: json['year'] as int,
        entitlement: json['entitlement'] as int? ?? 0,
        adjustment: json['adjustment'] as int? ?? 0,
        used: json['used'] as int? ?? 0,
        pending: json['pending'] as int? ?? 0,
        remaining: json['remaining'] as int? ?? 0,
        eligibleFrom: json['eligible_from'] == null ? null : DateTime.parse(json['eligible_from'] as String),
      );

  final int year;
  final int entitlement;
  final int adjustment;
  final int used;
  final int pending;
  final int remaining;
  final DateTime? eligibleFrom;

  /// Belum genap 12 bulan kerja pada tahun ini.
  bool get notYetEligible => entitlement == 0 && adjustment == 0 && eligibleFrom != null;
}

/// Lampiran yang dipilih dari kamera, galeri, atau berkas PDF.
class PickedAttachment {
  const PickedAttachment({required this.name, required this.bytes});

  final String name;
  final Uint8List bytes;

  bool get isPdf => name.toLowerCase().endsWith('.pdf');
}

/// Hasil kirim/ubah pengajuan, termasuk peringatan (mis. masa pemberitahuan resign kurang).
class RequestResult {
  const RequestResult(this.message, this.request, {this.warning});

  final String message;
  final EmployeeRequest request;
  final String? warning;
}

class AppNotification {
  const AppNotification({
    required this.id,
    required this.title,
    required this.body,
    required this.createdAt,
    this.kind,
    this.requestKind,
    this.requestId,
    this.readAt,
  });

  factory AppNotification.fromJson(Map<String, dynamic> json) => AppNotification(
        id: json['id'] as String,
        title: json['title'] as String? ?? '',
        body: json['body'] as String? ?? '',
        createdAt: parseServerTime(json['created_at'] as String),
        kind: json['kind'] as String?,
        requestKind: json['request_type'] == null ? null : RequestKind.parse(json['request_type'] as String),
        requestId: json['request_id'] as int?,
        readAt: json['read_at'] == null ? null : parseServerTime(json['read_at'] as String),
      );

  final String id;
  final String title;
  final String body;
  final DateTime createdAt;

  /// approval_requested, request_progressed, request_decided, payslip_released.
  final String? kind;
  final RequestKind? requestKind;
  final int? requestId;
  final DateTime? readAt;

  bool get isRead => readAt != null;
}

class NotificationPage {
  const NotificationPage({required this.items, required this.unread});

  final List<AppNotification> items;
  final int unread;
}
