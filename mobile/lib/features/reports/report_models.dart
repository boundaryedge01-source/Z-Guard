/// Model laporan pos (informasi & temuan) dan balasannya (perintah, tindak lanjut, tanggapan).
library;

import 'package:material_ui/material_ui.dart';

import '../../core/models.dart';
import '../../core/theme.dart';

enum ReportKind {
  info('info', 'Informasi'),
  finding('finding', 'Temuan');

  const ReportKind(this.value, this.label);

  final String value;
  final String label;

  static ReportKind parse(String? value) => ReportKind.values.firstWhere((k) => k.value == value, orElse: () => ReportKind.info);
}

enum ReportAudience {
  allPost('all_post', 'Semua petugas pos', 'Petugas di pos yang sama dan atasan'),
  supervisor('supervisor', 'Atasan saja', 'Hanya atasan langsung');

  const ReportAudience(this.value, this.label, this.description);

  final String value;
  final String label;
  final String description;

  static ReportAudience parse(String? value) =>
      ReportAudience.values.firstWhere((a) => a.value == value, orElse: () => ReportAudience.supervisor);
}

enum ReportStatus {
  open('open', 'Baru'),
  inProgress('in_progress', 'Ditindaklanjuti'),
  closed('closed', 'Selesai');

  const ReportStatus(this.value, this.label);

  final String value;
  final String label;

  static ReportStatus parse(String? value) => ReportStatus.values.firstWhere((s) => s.value == value, orElse: () => ReportStatus.open);

  Color get color => switch (this) {
        ReportStatus.open => ZColors.warning,
        ReportStatus.inProgress => ZColors.primary,
        ReportStatus.closed => ZColors.success,
      };
}

class ReportReply {
  const ReportReply({
    required this.id,
    required this.kind,
    required this.kindLabel,
    required this.body,
    this.author,
    this.isMine = false,
    this.photoUrl,
    this.createdAt,
  });

  factory ReportReply.fromJson(Map<String, dynamic> json) => ReportReply(
        id: json['id'] as int,
        kind: json['kind'] as String? ?? 'comment',
        kindLabel: json['kind_label'] as String? ?? '',
        body: json['body'] as String? ?? '',
        author: json['author'] as String?,
        isMine: json['is_mine'] as bool? ?? false,
        photoUrl: json['photo_url'] as String?,
        createdAt: json['created_at'] == null ? null : parseServerTime(json['created_at'] as String),
      );

  final int id;

  /// command (perintah atasan), follow_up (tindak lanjut petugas), comment (tanggapan).
  final String kind;
  final String kindLabel;
  final String body;
  final String? author;
  final bool isMine;
  final String? photoUrl;
  final DateTime? createdAt;

  bool get isCommand => kind == 'command';

  Color get color => switch (kind) {
        'command' => ZColors.danger,
        'follow_up' => ZColors.primary,
        _ => ZColors.muted,
      };
}

class PostReport {
  const PostReport({
    required this.id,
    required this.kind,
    required this.audience,
    required this.status,
    required this.statusLabel,
    required this.title,
    required this.body,
    required this.replies,
    this.photoUrl,
    this.reporterName,
    this.area,
    this.isMine = false,
    this.fromPatrol = false,
    this.patrolCheckpoint,
    this.patrolRoundId,
    this.repliesCount = 0,
    this.canReply = false,
    this.canCommand = false,
    this.canClose = false,
    this.closedAt,
    this.closedBy,
    this.createdAt,
  });

  factory PostReport.fromJson(Map<String, dynamic> json) {
    final patrol = json['patrol'] as Map<String, dynamic>?;
    final replies = (json['replies'] as List<dynamic>? ?? [])
        .map((e) => ReportReply.fromJson(e as Map<String, dynamic>))
        .toList();

    return PostReport(
      id: json['id'] as int,
      kind: ReportKind.parse(json['kind'] as String?),
      audience: ReportAudience.parse(json['audience'] as String?),
      status: ReportStatus.parse(json['status'] as String?),
      statusLabel: json['status_label'] as String? ?? '',
      title: json['title'] as String? ?? '',
      body: json['body'] as String? ?? '',
      photoUrl: json['photo_url'] as String?,
      reporterName: (json['reporter'] as Map?)?['name'] as String?,
      area: json['area'] as String?,
      isMine: json['is_mine'] as bool? ?? false,
      fromPatrol: json['from_patrol'] as bool? ?? false,
      patrolCheckpoint: patrol?['checkpoint'] as String?,
      patrolRoundId: patrol?['round_id'] as int?,
      replies: replies,
      repliesCount: json['replies_count'] as int? ?? replies.length,
      canReply: json['can_reply'] as bool? ?? false,
      canCommand: json['can_command'] as bool? ?? false,
      canClose: json['can_close'] as bool? ?? false,
      closedAt: json['closed_at'] == null ? null : parseServerTime(json['closed_at'] as String),
      closedBy: json['closed_by'] as String?,
      createdAt: json['created_at'] == null ? null : parseServerTime(json['created_at'] as String),
    );
  }

  final int id;
  final ReportKind kind;
  final ReportAudience audience;
  final ReportStatus status;
  final String statusLabel;
  final String title;
  final String body;
  final String? photoUrl;
  final String? reporterName;
  final String? area;
  final bool isMine;
  final bool fromPatrol;
  final String? patrolCheckpoint;
  final int? patrolRoundId;
  final List<ReportReply> replies;
  final int repliesCount;
  final bool canReply;
  final bool canCommand;
  final bool canClose;
  final DateTime? closedAt;
  final String? closedBy;
  final DateTime? createdAt;

  bool get isFinding => kind == ReportKind.finding;
  bool get isClosed => status == ReportStatus.closed;
}
