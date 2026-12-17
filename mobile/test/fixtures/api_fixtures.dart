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

Map<String, dynamic> payslipJson({int id = 31, bool viewed = false, bool withItems = false}) => {
      'id': id,
      'period': {
        'code': '2026-12',
        'label': 'Desember 2026',
        'year': 2026,
        'month': 12,
        'start_date': '2026-12-01',
        'end_date': '2026-12-31',
      },
      'gross': 5940000,
      'deductions': 817000,
      'net': 5123000,
      'released_at': '2027-01-04T09:00:00+07:00',
      'viewed_at': viewed ? '2027-01-04T10:00:00+07:00' : null,
      'pdf_url': 'https://demo.zguard.test/api/v1/payslips/$id/pdf',
      if (withItems) ...{
        'pph21': 268000,
        'bpjs_employee': 349000,
        'bpjs_company': 612000,
        'items': [
          {'code': 'GAPOK', 'name': 'Gaji pokok', 'type': 'earning', 'type_label': 'Pendapatan', 'quantity_label': null, 'amount': 5000000},
          {'code': 'UANG_MAKAN', 'name': 'Uang makan', 'type': 'earning', 'type_label': 'Pendapatan', 'quantity_label': '22 hari', 'amount': 440000},
          {'code': 'TUNJ_JABATAN', 'name': 'Tunjangan jabatan', 'type': 'earning', 'type_label': 'Pendapatan', 'quantity_label': null, 'amount': 500000},
          {'code': 'PPH21', 'name': 'PPh 21', 'type': 'deduction', 'type_label': 'Potongan', 'quantity_label': null, 'amount': 268000},
          {'code': 'KASBON', 'name': 'Cicilan kasbon', 'type': 'deduction', 'type_label': 'Potongan', 'quantity_label': '1/4', 'amount': 200000},
          {'code': 'BPJS_KES_CO', 'name': 'BPJS Kesehatan (perusahaan)', 'type': 'company', 'type_label': 'Ditanggung perusahaan', 'quantity_label': null, 'amount': 220000},
        ],
        'warnings': ['Status PTKP belum diisi, dihitung sebagai TK/0.'],
      },
    };

const loanSummaryJson = {
  'outstanding': 600000,
  'active_loans': 1,
  'next_installment': {'period': '2027-02', 'amount': 200000},
  'max_tenor': 6,
  'max_amount': 3000000,
  'min_amount': 50000,
};

Map<String, dynamic> loanRequestJson({int id = 41, String status = 'approved'}) => {
      ...leaveRequestJson(id: id, status: status),
      'type': 'loan',
      'type_label': 'Kasbon',
      'summary': 'Rp 800.000, dicicil 4 bulan',
      'reason': 'Biaya sekolah anak',
      'details': {
        'amount': 800000,
        'amount_label': 'Rp 800.000',
        'tenor_months': 4,
        'outstanding': 600000,
        'installments': [
          {'sequence': 1, 'period': '2027-01', 'amount': 200000, 'paid': true},
          {'sequence': 2, 'period': '2027-02', 'amount': 200000, 'paid': false},
          {'sequence': 3, 'period': '2027-03', 'amount': 200000, 'paid': false},
          {'sequence': 4, 'period': '2027-04', 'amount': 200000, 'paid': false},
        ],
      },
    };

const expenditureOptionsJson = {
  'data': [
    {'id': 7, 'name': 'Seragam & perlengkapan personel', 'kind': 'opex', 'kind_label': 'OPEX (biaya)'},
    {'id': 3, 'name': 'Pembelian Peralatan Keamanan', 'kind': 'capex', 'kind_label': 'CAPEX (aset)'},
  ],
  'budgets': {
    'opex': {'budget': 5000000, 'used': 1000000, 'remaining': 4000000},
    'capex': null,
  },
};

Map<String, dynamic> expenditureRequestJson({int id = 51, String status = 'pending', bool canApprove = false}) => {
      ...leaveRequestJson(id: id, status: status, canApprove: canApprove),
      'type': 'expenditure',
      'type_label': 'Pengeluaran',
      'summary': 'Seragam & perlengkapan personel, Rp 4.300.000',
      'reason': 'Seragam personel baru',
      'details': {
        'kind': 'opex',
        'kind_label': 'OPEX (biaya)',
        'category': {'id': 7, 'name': 'Seragam & perlengkapan personel'},
        'vendor': 'Toko Seragam',
        'items': [
          {'name': 'Seragam PDL', 'qty': 10, 'price': 350000, 'subtotal': 3500000},
          {'name': 'Sepatu PDL', 'qty': 2, 'price': 400000, 'subtotal': 800000},
        ],
        'amount': 4300000,
        'amount_label': 'Rp 4.300.000',
        'budget_warning': 'Melebihi anggaran divisi sebesar Rp 300.000 (sisa anggaran Rp 4.000.000).',
        'realized': false,
        'realized_on': null,
        'actual_amount': null,
      },
    };

Map<String, dynamic> heldAssetJson({int assignmentId = 5, bool confirmed = false}) => {
      'assignment_id': assignmentId,
      'asset': {
        'id': 9,
        'code': 'AST-2027-0001',
        'name': 'HT Motorola',
        'category': 'Peralatan Keamanan (HT, CCTV, Metal Detector)',
        'serial_no': 'HT-001',
        'status': 'assigned',
        'status_label': 'Dipegang pegawai',
      },
      'assigned_at': '2027-01-12T09:00:00+07:00',
      'assigned_by': 'Admin HR',
      'note': 'Untuk pos depan',
      'confirmed_at': confirmed ? '2027-01-12T10:00:00+07:00' : null,
      'needs_confirmation': !confirmed,
    };
