/// Model slip gaji dan ringkasan kasbon dari API v1.
library;

import '../../core/models.dart';

enum PayslipLineType {
  earning('Pendapatan'),
  deduction('Potongan'),
  company('Ditanggung perusahaan');

  const PayslipLineType(this.label);

  final String label;

  static PayslipLineType parse(String? value) =>
      PayslipLineType.values.firstWhere((t) => t.name == value, orElse: () => PayslipLineType.earning);
}

class PayslipLine {
  const PayslipLine({required this.code, required this.name, required this.type, required this.amount, this.quantityLabel});

  factory PayslipLine.fromJson(Map<String, dynamic> json) => PayslipLine(
        code: json['code'] as String? ?? '',
        name: json['name'] as String? ?? '',
        type: PayslipLineType.parse(json['type'] as String?),
        amount: json['amount'] as int? ?? 0,
        quantityLabel: json['quantity_label'] as String?,
      );

  final String code;
  final String name;
  final PayslipLineType type;
  final int amount;

  /// Keterangan jumlah, mis. "22 hari" atau "3,5 jam".
  final String? quantityLabel;
}

/// Slip gaji satu periode. [lines] hanya terisi pada halaman detail.
class Payslip {
  const Payslip({
    required this.id,
    required this.periodCode,
    required this.periodLabel,
    required this.gross,
    required this.deductions,
    required this.net,
    this.startDate,
    this.endDate,
    this.releasedAt,
    this.viewedAt,
    this.pph21,
    this.bpjsEmployee,
    this.bpjsCompany,
    this.lines = const [],
    this.warnings = const [],
  });

  factory Payslip.fromJson(Map<String, dynamic> json) {
    final period = json['period'] as Map<String, dynamic>? ?? const {};

    return Payslip(
      id: json['id'] as int,
      periodCode: period['code'] as String? ?? '',
      periodLabel: period['label'] as String? ?? '',
      startDate: period['start_date'] == null ? null : DateTime.parse(period['start_date'] as String),
      endDate: period['end_date'] == null ? null : DateTime.parse(period['end_date'] as String),
      gross: json['gross'] as int? ?? 0,
      deductions: json['deductions'] as int? ?? 0,
      net: json['net'] as int? ?? 0,
      releasedAt: json['released_at'] == null ? null : parseServerTime(json['released_at'] as String),
      viewedAt: json['viewed_at'] == null ? null : parseServerTime(json['viewed_at'] as String),
      pph21: json['pph21'] as int?,
      bpjsEmployee: json['bpjs_employee'] as int?,
      bpjsCompany: json['bpjs_company'] as int?,
      lines: (json['items'] as List<dynamic>? ?? [])
          .map((e) => PayslipLine.fromJson(e as Map<String, dynamic>))
          .toList(),
      warnings: (json['warnings'] as List<dynamic>? ?? []).map((e) => e.toString()).toList(),
    );
  }

  final int id;

  /// Kode periode, mis. "2026-12".
  final String periodCode;
  final String periodLabel;
  final DateTime? startDate;
  final DateTime? endDate;
  final int gross;
  final int deductions;
  final int net;
  final DateTime? releasedAt;
  final DateTime? viewedAt;
  final int? pph21;
  final int? bpjsEmployee;
  final int? bpjsCompany;
  final List<PayslipLine> lines;
  final List<String> warnings;

  bool get isNew => viewedAt == null;

  List<PayslipLine> linesOf(PayslipLineType type) => lines.where((l) => l.type == type).toList();
}

/// Sisa kasbon dan batas pengajuan.
class LoanSummary {
  const LoanSummary({
    required this.outstanding,
    required this.activeLoans,
    required this.maxTenor,
    required this.minAmount,
    this.maxAmount,
    this.nextPeriod,
    this.nextAmount,
  });

  factory LoanSummary.fromJson(Map<String, dynamic> json) {
    final next = json['next_installment'] as Map<String, dynamic>?;

    return LoanSummary(
      outstanding: json['outstanding'] as int? ?? 0,
      activeLoans: json['active_loans'] as int? ?? 0,
      maxTenor: json['max_tenor'] as int? ?? 12,
      minAmount: json['min_amount'] as int? ?? 50000,
      maxAmount: json['max_amount'] as int?,
      nextPeriod: next?['period'] as String?,
      nextAmount: next?['amount'] as int?,
    );
  }

  final int outstanding;
  final int activeLoans;
  final int maxTenor;
  final int minAmount;

  /// Null berarti tidak dibatasi perusahaan.
  final int? maxAmount;

  /// Periode cicilan berikutnya, mis. "2027-02".
  final String? nextPeriod;
  final int? nextAmount;
}
