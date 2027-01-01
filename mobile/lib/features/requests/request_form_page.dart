import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/format.dart';
import '../../core/models.dart';
import '../../core/theme.dart';
import '../attendance/attendance_repository.dart';
import '../home/home_repository.dart';
import '../payslips/payslips_repository.dart';
import 'request_models.dart';
import 'request_widgets.dart';
import 'requests_repository.dart';

/// Shift yang bisa dipilih untuk koreksi absensi (shift area pegawai).
final correctionShiftsProvider = FutureProvider.autoDispose<List<Shift>>(
  (ref) async => (await ref.watch(attendanceRepositoryProvider).todayShifts()).shifts,
);

/// Form buat/ubah pengajuan. Field menyesuaikan jenis; aturan detail tetap divalidasi server.
class RequestFormPage extends ConsumerStatefulWidget {
  const RequestFormPage({super.key, required this.kind, this.initial, this.initialDate});

  final RequestKind kind;

  /// Diisi saat mengubah pengajuan yang masih menunggu.
  final EmployeeRequest? initial;

  /// Tanggal awal, mis. dari riwayat absensi saat mengajukan koreksi.
  final DateTime? initialDate;

  @override
  ConsumerState<RequestFormPage> createState() => _RequestFormPageState();
}

class _RequestFormPageState extends ConsumerState<RequestFormPage> {
  final _formKey = GlobalKey<FormState>();
  final _reason = TextEditingController();
  final _amount = TextEditingController();

  int? _leaveTypeId;
  DateTime? _startDate;
  DateTime? _endDate;
  TimeOfDay? _startTime;
  TimeOfDay? _endTime;
  String _correctionStatus = 'hadir';
  int? _shiftId;
  PickedAttachment? _attachment;
  int _tenor = 1;
  int? _categoryId;
  final _vendor = TextEditingController();
  final List<_ItemRow> _items = [_ItemRow()];
  final _itemName = TextEditingController();
  final _quantity = TextEditingController(text: '1');
  final _unit = TextEditingController();

  bool _submitting = false;
  bool _showErrors = false;
  Map<String, String> _serverErrors = const {};
  String? _serverMessage;

  bool get _isEdit => widget.initial != null;

  @override
  void initState() {
    super.initState();
    final initial = widget.initial;
    _startDate = widget.initialDate;
    if (initial == null) {
      if (widget.kind == RequestKind.overtime) {
        _startDate ??= _today;
      }
      return;
    }

    _reason.text = initial.reason;
    switch (widget.kind) {
      case RequestKind.leave:
        _leaveTypeId = initial.leaveTypeId;
        _startDate = initial.detailDate('start_date');
        _endDate = initial.detailDate('end_date');
      case RequestKind.overtime:
        _startDate = initial.detailDate('work_date');
        _startTime = _parseTime(initial.detail('start_time'));
        _endTime = _parseTime(initial.detail('end_time'));
      case RequestKind.resignation:
        _startDate = initial.detailDate('last_working_date');
      case RequestKind.attendanceCorrection:
        _startDate = initial.detailDate('work_date');
        _correctionStatus = initial.detail('requested_status') ?? 'hadir';
        _shiftId = (initial.details['shift'] as Map?)?['id'] as int?;
        _startTime = _parseTime(initial.detail('requested_check_in'));
        _endTime = _parseTime(initial.detail('requested_check_out'));
      case RequestKind.loan:
        _amount.text = initial.detail('amount') ?? '';
        _tenor = initial.details['tenor_months'] as int? ?? 1;
      case RequestKind.expenditure:
        _categoryId = (initial.details['category'] as Map?)?['id'] as int?;
        _vendor.text = initial.detail('vendor') ?? '';
        final items = initial.expenditureItems;
        if (items.isNotEmpty) {
          for (final row in _items) {
            row.dispose();
          }
          _items
            ..clear()
            ..addAll(items.map(_ItemRow.from));
        }
      case RequestKind.supply:
        _itemName.text = initial.detail('item_name') ?? '';
        _quantity.text = initial.detail('quantity') ?? '1';
        _unit.text = initial.detail('unit') ?? '';
    }
  }

  @override
  void dispose() {
    _reason.dispose();
    _amount.dispose();
    _vendor.dispose();
    _itemName.dispose();
    _quantity.dispose();
    _unit.dispose();
    for (final row in _items) {
      row.dispose();
    }
    super.dispose();
  }

  DateTime get _today {
    final now = DateTime.now();

    return DateTime(now.year, now.month, now.day);
  }

  static TimeOfDay? _parseTime(String? value) {
    if (value == null || !value.contains(':')) {
      return null;
    }
    final parts = value.split(':');

    return TimeOfDay(hour: int.parse(parts[0]), minute: int.parse(parts[1]));
  }

  static String _formatTime(TimeOfDay time) =>
      '${time.hour.toString().padLeft(2, '0')}:${time.minute.toString().padLeft(2, '0')}';

  LeaveType? _leaveType(List<LeaveType> types) => types.where((t) => t.id == _leaveTypeId).firstOrNull;

  /// Pesan error lokal per field, ditampilkan setelah tombol kirim ditekan.
  Map<String, String> _localErrors(List<LeaveType> types) {
    final errors = <String, String>{};
    switch (widget.kind) {
      case RequestKind.leave:
        if (_leaveTypeId == null) errors['leave_type_id'] = 'Pilih jenis izin.';
        if (_startDate == null) errors['start_date'] = 'Pilih tanggal mulai.';
        if (_endDate == null) {
          errors['end_date'] = 'Pilih tanggal selesai.';
        } else if (_startDate != null && _endDate!.isBefore(_startDate!)) {
          errors['end_date'] = 'Tanggal selesai tidak boleh sebelum tanggal mulai.';
        }
        if ((_leaveType(types)?.requiresAttachment ?? false) && _attachment == null && widget.initial?.attachmentUrl == null) {
          errors['attachment'] = 'Jenis izin ini wajib melampirkan bukti.';
        }
      case RequestKind.overtime:
        if (_startDate == null) errors['work_date'] = 'Pilih tanggal lembur.';
        if (_startTime == null) errors['start_time'] = 'Pilih jam mulai.';
        if (_endTime == null) errors['end_time'] = 'Pilih jam selesai.';
      case RequestKind.resignation:
        if (_startDate == null) errors['last_working_date'] = 'Pilih hari kerja terakhir.';
      case RequestKind.attendanceCorrection:
        if (_startDate == null) errors['work_date'] = 'Pilih tanggal yang dikoreksi.';
        if (_correctionStatus == 'hadir' && _startTime == null && _endTime == null) {
          errors['requested_check_in'] = 'Isi jam masuk dan/atau jam pulang yang benar.';
        }
      case RequestKind.loan:
        final summary = ref.read(loanSummaryProvider).value;
        final amount = _amountValue;
        if (amount == null || amount <= 0) {
          errors['amount'] = 'Isi nominal kasbon.';
        } else if (amount < (summary?.minAmount ?? 50000)) {
          errors['amount'] = 'Nominal kasbon minimal ${Fmt.money(summary?.minAmount ?? 50000)}.';
        } else if (summary?.maxAmount != null && amount > summary!.maxAmount!) {
          errors['amount'] = 'Nominal kasbon maksimal ${Fmt.money(summary.maxAmount!)}.';
        }
      case RequestKind.expenditure:
        if (_categoryId == null) errors['expenditure_category_id'] = 'Pilih kategori pengeluaran.';
        final filled = _items.where((row) => !row.isBlank).toList();
        if (filled.isEmpty) {
          errors['items'] = 'Isi minimal satu barang/jasa.';
        } else if (filled.any((row) => !row.isComplete)) {
          errors['items'] = 'Setiap barang wajib punya nama, jumlah, dan harga satuan.';
        }
      case RequestKind.supply:
        if (_itemName.text.trim().isEmpty) errors['item_name'] = 'Tulis nama barang yang dibutuhkan.';
        final quantity = int.tryParse(_quantity.text.trim());
        if (quantity == null || quantity < 1) {
          errors['quantity'] = 'Jumlah minimal 1.';
        } else if (quantity > 999) {
          errors['quantity'] = 'Jumlah maksimal 999.';
        }
    }
    if (_reason.text.trim().isEmpty) {
      errors['reason'] = switch (widget.kind) {
        RequestKind.loan || RequestKind.expenditure => 'Keperluan wajib diisi.',
        RequestKind.supply => 'Tuliskan untuk apa barang ini dibutuhkan.',
        _ => 'Alasan wajib diisi.',
      };
    }

    return errors;
  }

  /// Nominal kasbon dari isian (titik pemisah ribuan diabaikan).
  int? get _amountValue => int.tryParse(_amount.text.replaceAll(RegExp(r'[^0-9]'), ''));

  String? _error(String field, List<LeaveType> types) =>
      _serverErrors[field] ?? (_showErrors ? _localErrors(types)[field] : null);

  Map<String, Object?> _fields() => switch (widget.kind) {
        RequestKind.leave => {
            'leave_type_id': _leaveTypeId,
            'start_date': Fmt.apiDate(_startDate!),
            'end_date': Fmt.apiDate(_endDate!),
            'reason': _reason.text.trim(),
          },
        RequestKind.overtime => {
            'work_date': Fmt.apiDate(_startDate!),
            'start_time': _formatTime(_startTime!),
            'end_time': _formatTime(_endTime!),
            'reason': _reason.text.trim(),
          },
        RequestKind.resignation => {
            'last_working_date': Fmt.apiDate(_startDate!),
            'reason': _reason.text.trim(),
          },
        RequestKind.attendanceCorrection => {
            'work_date': Fmt.apiDate(_startDate!),
            'requested_status': _correctionStatus,
            'shift_id': _correctionStatus == 'hadir' ? _shiftId : null,
            'requested_check_in': _correctionStatus == 'hadir' && _startTime != null ? _formatTime(_startTime!) : null,
            'requested_check_out': _correctionStatus == 'hadir' && _endTime != null ? _formatTime(_endTime!) : null,
            'reason': _reason.text.trim(),
          },
        RequestKind.loan => {
            'amount': _amountValue,
            'tenor_months': _tenor,
            'reason': _reason.text.trim(),
          },
        RequestKind.expenditure => {
            'expenditure_category_id': _categoryId,
            'vendor': _vendor.text.trim().isEmpty ? null : _vendor.text.trim(),
            'items': [for (final row in _items) if (!row.isBlank) row.toItem().toJson()],
            'reason': _reason.text.trim(),
          },
        RequestKind.supply => {
            'item_name': _itemName.text.trim(),
            'quantity': int.tryParse(_quantity.text.trim()),
            'unit': _unit.text.trim().isEmpty ? null : _unit.text.trim(),
            'reason': _reason.text.trim(),
          },
      };

  Future<void> _submit(List<LeaveType> types) async {
    setState(() {
      _showErrors = true;
      _serverErrors = const {};
      _serverMessage = null;
    });
    if (_localErrors(types).isNotEmpty) {
      return;
    }

    setState(() => _submitting = true);
    final repository = ref.read(requestsRepositoryProvider);
    try {
      final result = _isEdit
          ? await repository.update(widget.kind, widget.initial!.id, _fields(), attachment: _attachment)
          : await repository.create(widget.kind, _fields(), attachment: _attachment);
      ref
        ..invalidate(myRequestsProvider)
        ..invalidate(leaveBalanceProvider)
        ..invalidate(loanSummaryProvider)
        ..invalidate(expenditureOptionsProvider)
        ..invalidate(homeProvider);
      if (!mounted) {
        return;
      }

      if (result.warning != null) {
        await showDialog<void>(
          context: context,
          builder: (context) => AlertDialog(
            title: const Text('Pengajuan terkirim'),
            content: Text(result.warning!),
            actions: [TextButton(onPressed: () => Navigator.pop(context), child: const Text('Mengerti'))],
          ),
        );
      } else {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(result.message)));
      }
      if (!mounted) {
        return;
      }
      if (_isEdit) {
        context.pop();
      } else {
        context.pushReplacement('/requests/${widget.kind.path}/${result.request.id}');
      }
    } on ApiException catch (error) {
      final errors = error.data['errors'];
      setState(() {
        _serverMessage = error.message;
        _serverErrors = errors is Map
            ? {
                for (final entry in errors.entries)
                  entry.key.toString(): entry.value is List ? (entry.value as List).first.toString() : entry.value.toString(),
              }
            : const {};
      });
    } finally {
      if (mounted) {
        setState(() => _submitting = false);
      }
    }
  }

  Future<void> _pickDate({required DateTime? current, required ValueChanged<DateTime> onPicked, DateTime? first, DateTime? last}) async {
    final today = _today;
    final firstDate = first ?? today.subtract(const Duration(days: 60));
    final lastDate = last ?? today.add(const Duration(days: 365));
    var initial = current ?? today;
    if (initial.isBefore(firstDate)) initial = firstDate;
    if (initial.isAfter(lastDate)) initial = lastDate;

    final picked = await showDatePicker(context: context, initialDate: initial, firstDate: firstDate, lastDate: lastDate);
    if (picked != null) {
      setState(() {
        onPicked(picked);
        _serverErrors = const {};
      });
    }
  }

  Future<void> _pickTime({required TimeOfDay? current, required ValueChanged<TimeOfDay> onPicked}) async {
    final picked = await showTimePicker(
      context: context,
      initialTime: current ?? const TimeOfDay(hour: 17, minute: 0),
      builder: (context, child) =>
          MediaQuery(data: MediaQuery.of(context).copyWith(alwaysUse24HourFormat: true), child: child!),
    );
    if (picked != null) {
      setState(() {
        onPicked(picked);
        _serverErrors = const {};
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final types = widget.kind == RequestKind.leave ? (ref.watch(leaveTypesProvider).value ?? const <LeaveType>[]) : const <LeaveType>[];
    final leaveType = _leaveType(types);
    final attachmentRequired = leaveType?.requiresAttachment ?? false;

    return Scaffold(
      appBar: AppBar(title: Text(_isEdit ? 'Ubah ${widget.kind.label.toLowerCase()}' : widget.kind.createLabel)),
      body: Form(
        key: _formKey,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
          children: [
            if (_serverMessage != null) ...[
              InfoBanner(text: _serverMessage!, color: ZColors.danger, icon: Icons.error_outline_rounded),
              const SizedBox(height: 12),
            ],
            ..._typeFields(types, leaveType),
            const SizedBox(height: 16),
            TextFormField(
              key: const Key('reason'),
              controller: _reason,
              maxLines: 3,
              maxLength: 1000,
              onChanged: (_) => setState(() {}),
              decoration: InputDecoration(
                labelText: switch (widget.kind) {
                  RequestKind.overtime => 'Pekerjaan yang dilakukan',
                  RequestKind.loan || RequestKind.expenditure => 'Keperluan',
                  RequestKind.supply => 'Untuk apa barang ini dibutuhkan?',
                  _ => 'Alasan',
                },
                alignLabelWithHint: true,
                errorText: _error('reason', types),
              ),
            ),
            const SizedBox(height: 8),
            AttachmentField(
              value: _attachment,
              required: attachmentRequired,
              hasExisting: widget.initial?.attachmentUrl != null,
              errorText: _error('attachment', types),
              onChanged: (value) => setState(() => _attachment = value),
            ),
            const SizedBox(height: 24),
            FilledButton(
              onPressed: _submitting ? null : () => _submit(types),
              child: _submitting
                  ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5))
                  : Text(_isEdit ? 'Simpan perubahan' : 'Kirim pengajuan'),
            ),
          ],
        ),
      ),
    );
  }

  List<Widget> _typeFields(List<LeaveType> types, LeaveType? leaveType) {
    final today = _today;

    return switch (widget.kind) {
      RequestKind.leave => [
          DropdownButtonFormField<int>(
            key: const Key('leave_type'),
            initialValue: _leaveTypeId,
            isExpanded: true,
            decoration: InputDecoration(labelText: 'Jenis izin', errorText: _error('leave_type_id', types)),
            items: [for (final type in types) DropdownMenuItem(value: type.id, child: Text(type.name))],
            onChanged: (value) => setState(() => _leaveTypeId = value),
          ),
          if (leaveType != null && (leaveType.usesLeaveBalance || leaveType.deductsSalary)) ...[
            const SizedBox(height: 12),
            if (leaveType.usesLeaveBalance) _balanceBanner(),
            if (leaveType.deductsSalary)
              const InfoBanner(
                text: 'Jenis izin ini memotong gaji sesuai aturan perusahaan.',
                color: ZColors.warning,
                icon: Icons.payments_outlined,
              ),
          ],
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(
                child: _DateField(
                  label: 'Mulai',
                  value: _startDate,
                  errorText: _error('start_date', types),
                  onTap: () => _pickDate(
                    current: _startDate,
                    first: today.subtract(const Duration(days: 30)),
                    onPicked: (date) {
                      _startDate = date;
                      if (_endDate == null || _endDate!.isBefore(date)) {
                        _endDate = date;
                      }
                    },
                  ),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: _DateField(
                  label: 'Sampai',
                  value: _endDate,
                  errorText: _error('end_date', types),
                  onTap: () => _pickDate(
                    current: _endDate ?? _startDate,
                    first: _startDate ?? today.subtract(const Duration(days: 30)),
                    onPicked: (date) => _endDate = date,
                  ),
                ),
              ),
            ],
          ),
        ],
      RequestKind.overtime => [
          _DateField(
            label: 'Tanggal lembur',
            value: _startDate,
            errorText: _error('work_date', types),
            onTap: () => _pickDate(
              current: _startDate,
              first: today.subtract(const Duration(days: 7)),
              last: today.add(const Duration(days: 30)),
              onPicked: (date) => _startDate = date,
            ),
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(
                child: _TimeField(
                  label: 'Jam mulai',
                  value: _startTime,
                  errorText: _error('start_time', types),
                  onTap: () => _pickTime(current: _startTime, onPicked: (time) => _startTime = time),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: _TimeField(
                  label: 'Jam selesai',
                  value: _endTime,
                  errorText: _error('end_time', types),
                  onTap: () => _pickTime(current: _endTime ?? _startTime, onPicked: (time) => _endTime = time),
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          const Text(
            'Lembur hari kerja maksimal 4 jam/hari dan 18 jam/minggu. Jam selesai lebih kecil dari jam mulai '
            'dihitung sampai keesokan harinya.',
            style: TextStyle(color: ZColors.muted, fontSize: 12),
          ),
        ],
      RequestKind.resignation => [
          const InfoBanner(
            text: 'Ajukan paling lambat 30 hari sebelum hari kerja terakhir (one month notice). '
                'Pengajuan diteruskan ke atasan dan HRD.',
          ),
          const SizedBox(height: 12),
          _DateField(
            label: 'Hari kerja terakhir',
            value: _startDate,
            errorText: _error('last_working_date', types),
            onTap: () => _pickDate(
              current: _startDate ?? today.add(const Duration(days: 30)),
              first: today,
              onPicked: (date) => _startDate = date,
            ),
          ),
        ],
      RequestKind.attendanceCorrection => [
          _DateField(
            label: 'Tanggal yang dikoreksi',
            value: _startDate,
            errorText: _error('work_date', types),
            onTap: () => _pickDate(
              current: _startDate,
              first: today.subtract(const Duration(days: 30)),
              last: today,
              onPicked: (date) => _startDate = date,
            ),
          ),
          const SizedBox(height: 12),
          SegmentedButton<String>(
            segments: const [
              ButtonSegment(value: 'hadir', label: Text('Hadir'), icon: Icon(Icons.check_circle_outline)),
              ButtonSegment(value: 'libur', label: Text('Libur'), icon: Icon(Icons.weekend_outlined)),
            ],
            selected: {_correctionStatus},
            onSelectionChanged: (value) => setState(() => _correctionStatus = value.first),
          ),
          if (_correctionStatus == 'hadir') ...[
            const SizedBox(height: 12),
            _shiftField(types),
            const SizedBox(height: 12),
            Row(
              children: [
                Expanded(
                  child: _TimeField(
                    label: 'Jam masuk',
                    value: _startTime,
                    errorText: _error('requested_check_in', types),
                    onTap: () => _pickTime(
                      current: _startTime ?? const TimeOfDay(hour: 7, minute: 0),
                      onPicked: (time) => _startTime = time,
                    ),
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: _TimeField(
                    label: 'Jam pulang',
                    value: _endTime,
                    errorText: _error('requested_check_out', types),
                    onTap: () => _pickTime(current: _endTime, onPicked: (time) => _endTime = time),
                  ),
                ),
              ],
            ),
          ],
          const SizedBox(height: 8),
          const Text(
            'Untuk izin, sakit, atau cuti gunakan menu Izin & Cuti.',
            style: TextStyle(color: ZColors.muted, fontSize: 12),
          ),
        ],
      RequestKind.loan => _loanFields(types),
      RequestKind.expenditure => _expenditureFields(types),
      RequestKind.supply => _supplyFields(types),
    };
  }

  List<Widget> _supplyFields(List<LeaveType> types) {
    void clearError() => setState(() => _serverErrors = const {});

    return [
      const InfoBanner(
        text: 'Yang diminta barangnya, bukan uang. Atasan menyetujui, lalu barang dikirim ke pos. '
            'Tekan "Sudah diterima" setelah barang sampai.',
      ),
      const SizedBox(height: 12),
      TextFormField(
        key: const Key('item_name'),
        controller: _itemName,
        maxLength: 100,
        textCapitalization: TextCapitalization.sentences,
        onChanged: (_) => clearError(),
        decoration: InputDecoration(
          labelText: 'Nama barang',
          hintText: 'Mis. baterai senter AA',
          errorText: _error('item_name', types),
        ),
      ),
      const SizedBox(height: 4),
      Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            child: TextFormField(
              key: const Key('quantity'),
              controller: _quantity,
              keyboardType: TextInputType.number,
              onChanged: (_) => clearError(),
              decoration: InputDecoration(labelText: 'Jumlah', errorText: _error('quantity', types)),
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: TextFormField(
              key: const Key('unit'),
              controller: _unit,
              maxLength: 20,
              onChanged: (_) => clearError(),
              decoration: InputDecoration(labelText: 'Satuan (boleh kosong)', hintText: 'buah, pak, set', errorText: _error('unit', types)),
            ),
          ),
        ],
      ),
    ];
  }

  /// Pesan error server untuk baris barang (items.0.qty, dst.) digabung ke satu pesan.
  String? _itemsError(List<LeaveType> types) =>
      _error('items', types) ??
      _serverErrors.entries.where((e) => e.key.startsWith('items.')).map((e) => e.value).firstOrNull;

  List<Widget> _expenditureFields(List<LeaveType> types) {
    final options = ref.watch(expenditureOptionsProvider).value;
    final categories = options?.categories ?? const <ExpenditureCategory>[];
    final category = categories.where((c) => c.id == _categoryId).firstOrNull;
    final budget = category == null ? null : options?.budgets[category.kind];
    final total = _items.fold<int>(0, (sum, row) => sum + (row.isComplete ? row.toItem().subtotal : 0));
    final itemsError = _itemsError(types);

    return [
      const InfoBanner(
        text: 'Pengajuan diteruskan ke atasan dan Keuangan. Nominal besar dan pembelian aset (CAPEX) '
            'juga disetujui Direktur.',
      ),
      const SizedBox(height: 12),
      DropdownButtonFormField<int>(
        key: const Key('expenditure_category'),
        initialValue: categories.any((c) => c.id == _categoryId) ? _categoryId : null,
        isExpanded: true,
        decoration: InputDecoration(labelText: 'Kategori', errorText: _error('expenditure_category_id', types)),
        items: [
          for (final c in categories) DropdownMenuItem(value: c.id, child: Text('${c.name} (${c.kindLabel})')),
        ],
        onChanged: (value) => setState(() {
          _categoryId = value;
          _serverErrors = const {};
        }),
      ),
      const SizedBox(height: 12),
      TextFormField(
        key: const Key('vendor'),
        controller: _vendor,
        maxLength: 150,
        decoration: InputDecoration(labelText: 'Toko / vendor (opsional)', errorText: _error('vendor', types)),
      ),
      const Text('Barang / jasa', style: TextStyle(fontWeight: FontWeight.w600)),
      const SizedBox(height: 8),
      for (final (index, row) in _items.indexed)
        Padding(
          padding: const EdgeInsets.only(bottom: 12),
          child: Column(
            children: [
              Row(
                children: [
                  Expanded(
                    child: TextFormField(
                      key: Key('item_name_$index'),
                      controller: row.name,
                      onChanged: (_) => setState(() => _serverErrors = const {}),
                      decoration: InputDecoration(labelText: 'Barang / jasa ${index + 1}'),
                    ),
                  ),
                  IconButton(
                    tooltip: 'Hapus baris',
                    onPressed: _items.length == 1
                        ? null
                        : () => setState(() {
                              _items.removeAt(index).dispose();
                            }),
                    icon: const Icon(Icons.remove_circle_outline_rounded),
                  ),
                ],
              ),
              const SizedBox(height: 8),
              Row(
                children: [
                  Expanded(
                    flex: 2,
                    child: TextFormField(
                      key: Key('item_qty_$index'),
                      controller: row.qty,
                      keyboardType: TextInputType.number,
                      onChanged: (_) => setState(() => _serverErrors = const {}),
                      decoration: const InputDecoration(labelText: 'Jumlah'),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    flex: 3,
                    child: TextFormField(
                      key: Key('item_price_$index'),
                      controller: row.price,
                      keyboardType: TextInputType.number,
                      onChanged: (_) => setState(() => _serverErrors = const {}),
                      decoration: const InputDecoration(labelText: 'Harga satuan', prefixText: 'Rp '),
                    ),
                  ),
                  const SizedBox(width: 48),
                ],
              ),
            ],
          ),
        ),
      if (itemsError != null)
        Padding(
          padding: const EdgeInsets.only(bottom: 8),
          child: Text(itemsError, style: const TextStyle(color: ZColors.danger, fontSize: 12)),
        ),
      Align(
        alignment: Alignment.centerLeft,
        child: TextButton.icon(
          onPressed: _items.length >= 50 ? null : () => setState(() => _items.add(_ItemRow())),
          icon: const Icon(Icons.add_rounded),
          label: const Text('Tambah barang'),
        ),
      ),
      Align(
        alignment: Alignment.centerRight,
        child: Text(
          'Total ${Fmt.money(total)}',
          key: const Key('expenditure_total'),
          style: const TextStyle(fontWeight: FontWeight.w700),
        ),
      ),
      if (budget != null) ...[
        const SizedBox(height: 8),
        InfoBanner(
          text: total > budget.remaining
              ? 'Melebihi sisa anggaran divisi (${Fmt.money(budget.remaining < 0 ? 0 : budget.remaining)}). '
                  'Pengajuan tetap bisa dikirim, approver akan melihat peringatan ini.'
              : 'Sisa anggaran divisi ${category!.kindLabel}: ${Fmt.money(budget.remaining)}.',
          color: total > budget.remaining ? ZColors.warning : null,
        ),
      ],
    ];
  }

  List<Widget> _loanFields(List<LeaveType> types) {
    final summary = ref.watch(loanSummaryProvider).value;
    final maxTenor = summary?.maxTenor ?? 12;
    final tenor = _tenor.clamp(1, maxTenor);
    final amount = _amountValue;

    return [
      InfoBanner(
        text: 'Kasbon dipotong dari gaji mulai bulan setelah disetujui, dibagi rata sesuai lama cicilan. '
            'Minimal ${Fmt.money(summary?.minAmount ?? 50000)}'
            '${summary?.maxAmount != null ? ', maksimal ${Fmt.money(summary!.maxAmount!)}' : ''}.',
      ),
      const SizedBox(height: 12),
      TextFormField(
        key: const Key('loan_amount'),
        controller: _amount,
        keyboardType: TextInputType.number,
        onChanged: (_) => setState(() => _serverErrors = const {}),
        decoration: InputDecoration(
          labelText: 'Nominal kasbon',
          prefixText: 'Rp ',
          helperText: amount != null && amount > 0 ? Fmt.money(amount) : null,
          errorText: _error('amount', types),
        ),
      ),
      const SizedBox(height: 12),
      DropdownButtonFormField<int>(
        key: const Key('loan_tenor'),
        initialValue: tenor,
        isExpanded: true,
        decoration: InputDecoration(labelText: 'Lama cicilan', errorText: _error('tenor_months', types)),
        items: [for (var month = 1; month <= maxTenor; month++) DropdownMenuItem(value: month, child: Text('$month bulan'))],
        onChanged: (value) => setState(() => _tenor = value ?? 1),
      ),
      if (amount != null && amount > 0) ...[
        const SizedBox(height: 8),
        Text(
          'Perkiraan potongan ${Fmt.money(amount ~/ tenor)} per bulan.',
          style: const TextStyle(color: ZColors.muted, fontSize: 12),
        ),
      ],
    ];
  }

  Widget _balanceBanner() {
    final balance = ref.watch(leaveBalanceProvider).value;
    if (balance == null) {
      return const SizedBox.shrink();
    }

    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: InfoBanner(
        text: balance.notYetEligible
            ? 'Belum berhak cuti tahunan. Berhak mulai ${Fmt.shortDate(balance.eligibleFrom!)}.'
            : 'Sisa cuti tahunan ${balance.year}: ${balance.remaining} hari.',
      ),
    );
  }

  Widget _shiftField(List<LeaveType> types) {
    final shifts = ref.watch(correctionShiftsProvider).value ?? const <Shift>[];
    final selected = shifts.any((s) => s.id == _shiftId) ? _shiftId : null;

    return DropdownButtonFormField<int?>(
      initialValue: selected,
      isExpanded: true,
      decoration: InputDecoration(
        labelText: 'Shift',
        helperText: 'Kosongkan bila absen di tanggal itu sudah memakai shift yang benar.',
        errorText: _error('shift_id', types),
      ),
      items: [
        const DropdownMenuItem<int?>(value: null, child: Text('Tidak berubah')),
        for (final shift in shifts) DropdownMenuItem<int?>(value: shift.id, child: Text(shift.label)),
      ],
      onChanged: (value) => setState(() => _shiftId = value),
    );
  }
}

/// Isian satu baris barang/jasa; angka boleh memakai titik pemisah ribuan.
class _ItemRow {
  _ItemRow();

  _ItemRow.from(ExpenditureItem item) {
    name.text = item.name;
    qty.text = '${item.qty}';
    price.text = '${item.price}';
  }

  final name = TextEditingController();
  final qty = TextEditingController();
  final price = TextEditingController();

  static int _number(TextEditingController controller) =>
      int.tryParse(controller.text.replaceAll(RegExp(r'[^0-9]'), '')) ?? 0;

  bool get isBlank => name.text.trim().isEmpty && qty.text.trim().isEmpty && price.text.trim().isEmpty;

  bool get isComplete => name.text.trim().isNotEmpty && _number(qty) > 0 && _number(price) > 0;

  ExpenditureItem toItem() => ExpenditureItem(name: name.text.trim(), qty: _number(qty), price: _number(price));

  void dispose() {
    name.dispose();
    qty.dispose();
    price.dispose();
  }
}

class _DateField extends StatelessWidget {
  const _DateField({required this.label, required this.value, required this.onTap, this.errorText});

  final String label;
  final DateTime? value;
  final VoidCallback onTap;
  final String? errorText;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(ZRadius.card),
      child: InputDecorator(
        decoration: InputDecoration(
          labelText: label,
          errorText: errorText,
          suffixIcon: const Icon(Icons.calendar_today_outlined, size: 20),
        ),
        child: Text(value == null ? 'Pilih tanggal' : Fmt.shortDate(value!)),
      ),
    );
  }
}

class _TimeField extends StatelessWidget {
  const _TimeField({required this.label, required this.value, required this.onTap, this.errorText});

  final String label;
  final TimeOfDay? value;
  final VoidCallback onTap;
  final String? errorText;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(ZRadius.card),
      child: InputDecorator(
        decoration: InputDecoration(
          labelText: label,
          errorText: errorText,
          suffixIcon: const Icon(Icons.schedule_rounded, size: 20),
        ),
        child: Text(value == null ? '--:--' : _RequestFormPageState._formatTime(value!)),
      ),
    );
  }
}
