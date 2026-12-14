/// Contoh respons nyata dari API v1 (diambil saat uji end-to-end backend).
const checkInResponse = {
  'message': 'Absen masuk berhasil.',
  'data': {
    'id': 87,
    'work_date': '2026-12-09',
    'shift': {
      'id': 3,
      'name': 'CMO Malam',
      'start_time': '20:00',
      'end_time': '08:00',
      'label': 'CMO Malam: 20:00 - 08:00',
      'crosses_midnight': true,
      'late_tolerance_minutes': 0,
    },
    'area': {'id': 1, 'name': 'Head Office'},
    'scheduled_start': '2026-12-09T20:00:00+07:00',
    'scheduled_end': '2026-12-10T08:00:00+07:00',
    'check_in_at': '2026-12-10T01:38:01+07:00',
    'check_out_at': null,
    'check_in_photo_url': 'http://127.0.0.1:8000/api/v1/attendances/87/photo/in',
    'check_out_photo_url': null,
    'check_in_distance_m': 8,
    'check_out_distance_m': null,
    'status': 'terlambat',
    'status_label': 'Terlambat',
    'late_minutes': 338,
    'early_leave_minutes': null,
    'note': null,
  },
};

Map<String, dynamic> homeResponse({
  bool checkedIn = false,
  int pendingApprovals = 0,
  bool isApprover = false,
  int unreadNotifications = 0,
}) =>
    {
      'pending_approvals': pendingApprovals,
      'is_approver': isApprover,
      'unread_notifications': unreadNotifications,
      'greeting': 'Selamat Pagi',
      'call_name': 'Udin',
      'server_time': '2026-12-10T07:45:00+07:00',
      'current_attendance': checkedIn ? checkInResponse['data'] : null,
      'can_check_in': !checkedIn,
      'can_check_out': checkedIn,
      'summary': {'month': 12, 'year': 2026, 'hadir': 7, 'izin': 1, 'sakit': 0, 'terlambat': 2},
      'last_week': [
        {
          'id': 35,
          'work_date': '2026-12-09',
          'shift': {
            'id': 2,
            'name': 'CMO Pagi',
            'start_time': '08:00',
            'end_time': '20:00',
            'label': 'CMO Pagi: 08:00 - 20:00',
            'crosses_midnight': false,
            'late_tolerance_minutes': 0,
          },
          'scheduled_start': '2026-12-09T08:00:00+07:00',
          'scheduled_end': '2026-12-09T20:00:00+07:00',
          'check_in_at': '2026-12-09T07:52:00+07:00',
          'check_out_at': '2026-12-09T20:05:00+07:00',
          'check_in_photo_url': null,
          'check_out_photo_url': null,
          'check_in_distance_m': 5,
          'check_out_distance_m': 12,
          'status': 'hadir',
          'status_label': 'Hadir',
          'late_minutes': 0,
          'early_leave_minutes': 0,
          'note': null,
        },
      ],
    };

/// Pengajuan cuti seperti `RequestResource` di backend.
Map<String, dynamic> leaveRequestJson({
  int id = 12,
  String status = 'pending',
  bool canApprove = false,
  bool canEdit = false,
  String employeeName = 'Sarifudin',
}) =>
    {
      'id': id,
      'type': 'leave',
      'type_label': 'Izin / Cuti / Sakit',
      'status': status,
      'status_label': switch (status) {
        'approved' => 'Disetujui',
        'rejected' => 'Ditolak',
        'cancelled' => 'Dibatalkan',
        _ => 'Menunggu',
      },
      'summary': 'Cuti tahunan, 2 hari (21-22 Des 2026)',
      'reason': 'Menghadiri pernikahan saudara',
      'employee': {'id': 2, 'nip': 'A0225', 'name': employeeName, 'position': 'Anggota', 'department': 'Security Services'},
      'details': {
        'leave_type': {'id': 1, 'name': 'Cuti tahunan', 'deducts_salary': false},
        'start_date': '2026-12-21',
        'end_date': '2026-12-22',
        'days': 2,
      },
      'attachment_url': null,
      'current_step': status == 'pending' ? 1 : null,
      'steps': [
        {
          'sequence': 1,
          'label': 'Atasan langsung (Budi Santoso)',
          'status': status == 'pending' ? 'pending' : 'approved',
          'status_label': status == 'pending' ? 'Menunggu' : 'Disetujui',
          'acted_by': status == 'pending' ? null : 'Budi Santoso',
          'is_override': false,
          'note': status == 'pending' ? null : 'OK',
          'acted_at': status == 'pending' ? null : '2026-12-14T21:10:00+07:00',
        },
        {
          'sequence': 2,
          'label': 'Admin HR',
          'status': 'waiting',
          'status_label': 'Belum diproses',
          'acted_by': null,
          'is_override': false,
          'note': null,
          'acted_at': null,
        },
      ],
      'can_edit': canEdit,
      'can_cancel': canEdit,
      'can_approve': canApprove,
      'submitted_at': '2026-12-14T21:08:00+07:00',
      'decided_at': null,
    };

const overtimeRequestJson = {
  'id': 3,
  'type': 'overtime',
  'type_label': 'Lembur',
  'status': 'approved',
  'status_label': 'Disetujui',
  'summary': 'Minggu, 13 Des 2026, 17:30-20:00 (2,5 jam)',
  'reason': 'Pengamanan tambahan',
  'employee': {'id': 2, 'nip': 'A0225', 'name': 'Sarifudin', 'position': 'Anggota', 'department': 'Security Services'},
  'details': {
    'work_date': '2026-12-13',
    'start_time': '17:30',
    'end_time': '20:00',
    'minutes': 150,
    'hours_label': '2,5',
    'day_type': 'rest_day',
    'day_type_label': 'Hari istirahat mingguan',
    'multipliers': [
      {'hours': 2.5, 'multiplier': 2.0},
    ],
  },
  'attachment_url': 'http://demo.localhost/api/v1/requests/overtime/3/attachment',
  'current_step': null,
  'steps': [],
  'can_edit': false,
  'can_cancel': false,
  'can_approve': false,
  'submitted_at': '2026-12-14T21:08:00+07:00',
  'decided_at': '2026-12-14T21:30:00+07:00',
};

const leaveTypesJson = [
  {'id': 1, 'code': 'CUTI_TAHUNAN', 'name': 'Cuti tahunan', 'deducts_salary': false, 'requires_attachment': false, 'uses_leave_balance': true, 'quota_days': null},
  {'id': 2, 'code': 'SAKIT', 'name': 'Sakit dengan surat dokter', 'deducts_salary': false, 'requires_attachment': true, 'uses_leave_balance': false, 'quota_days': null},
];

const leaveBalanceJson = {
  'year': 2026,
  'entitlement': 12,
  'adjustment': 0,
  'used': 3,
  'pending': 2,
  'remaining': 7,
  'eligible_from': '2021-01-01',
};

const notificationJson = {
  'id': '9b1c',
  'kind': 'approval_requested',
  'title': 'Pengajuan menunggu persetujuan',
  'body': 'Sarifudin: Cuti tahunan, 2 hari (21-22 Des 2026)',
  'request_type': 'leave',
  'request_id': 12,
  'read_at': null,
  'created_at': '2026-12-14T21:08:00+07:00',
};
