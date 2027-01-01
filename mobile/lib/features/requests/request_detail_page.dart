import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/format.dart';
import '../../core/models.dart';
import '../../core/theme.dart';
import '../../core/widgets/common.dart';
import '../home/home_repository.dart';
import 'request_models.dart';
import 'request_widgets.dart';
import 'requests_repository.dart';

/// Detail pengajuan untuk pemohon (ubah/batal) maupun approver (setujui/tolak).
class RequestDetailPage extends ConsumerStatefulWidget {
  const RequestDetailPage({super.key, required this.kind, required this.id});

  final RequestKind kind;
  final int id;

  @override
  ConsumerState<RequestDetailPage> createState() => _RequestDetailPageState();
}

class _RequestDetailPageState extends ConsumerState<RequestDetailPage> {
  bool _busy = false;

  (RequestKind, int) get _args => (widget.kind, widget.id);

  Future<void> _run(Future<RequestResult> Function(RequestsRepository repository) action) async {
    setState(() => _busy = true);
    final messenger = ScaffoldMessenger.of(context);
    try {
      final result = await action(ref.read(requestsRepositoryProvider));
      messenger.showSnackBar(SnackBar(content: Text(result.message)));
      ref
        ..invalidate(requestDetailProvider(_args))
        ..invalidate(approvalInboxProvider)
        ..invalidate(approvalHistoryProvider)
        ..invalidate(myRequestsProvider)
        ..invalidate(homeProvider);
    } on ApiException catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(error.message)));
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }

  Future<void> _decide(EmployeeRequest request, {required bool approve}) async {
    final note = await showDecisionDialog(context, approve: approve);
    if (note == null) {
      return;
    }
    await _run(
      (repository) => approve
          ? repository.approve(request.kind, request.id, note: note.isEmpty ? null : note)
          : repository.reject(request.kind, request.id, note: note),
    );
  }

  Future<void> _cancel(EmployeeRequest request) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Batalkan pengajuan?'),
        content: const Text('Pengajuan tidak akan diproses lagi oleh atasan.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Tidak')),
          FilledButton(
            style: FilledButton.styleFrom(minimumSize: const Size(88, 44)),
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Batalkan'),
          ),
        ],
      ),
    );
    if (confirmed == true) {
      await _run((repository) => repository.cancel(request.kind, request.id));
    }
  }

  Future<void> _edit(EmployeeRequest request) async {
    await context.push('/requests/${request.kind.path}/${request.id}/edit', extra: request);
    if (mounted) {
      ref.invalidate(requestDetailProvider(_args));
    }
  }

  @override
  Widget build(BuildContext context) {
    final detail = ref.watch(requestDetailProvider(_args));

    return Scaffold(
      appBar: AppBar(title: Text(widget.kind.label)),
      body: switch (detail) {
        AsyncData(:final value) => _content(value),
        AsyncError(:final error) => ErrorView(error: error, onRetry: () => ref.invalidate(requestDetailProvider(_args))),
        _ => const Center(child: CircularProgressIndicator()),
      },
      bottomNavigationBar: switch (detail) {
        AsyncData(:final value) when value.canApprove || value.canEdit || value.canCancel => _actions(value),
        AsyncData(:final value) when value.details['can_mark_shipped'] == true => _deliveryAction(
            label: 'Tandai sudah dikirim',
            icon: Icons.local_shipping_outlined,
            onPressed: () => _run((repository) => repository.markShipped(value.id)),
          ),
        AsyncData(:final value) when value.details['can_mark_received'] == true => _deliveryAction(
            label: 'Barang sudah diterima',
            icon: Icons.inventory_2_outlined,
            onPressed: () => _run((repository) => repository.markReceived(value.id)),
          ),
        _ => null,
      },
    );
  }

  Widget _content(EmployeeRequest request) {
    return RefreshIndicator(
      onRefresh: () => ref.refresh(requestDetailProvider(_args).future),
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
        children: [
          Card(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          request.leaveTypeName ?? request.typeLabel,
                          style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700),
                        ),
                      ),
                      RequestStatusChip(request.status, label: request.statusLabel),
                    ],
                  ),
                  const SizedBox(height: 4),
                  Text(request.summary, style: const TextStyle(color: ZColors.muted)),
                  const Divider(height: 24),
                  DetailRow('Pemohon', request.employee.name),
                  if (request.employee.position != null || request.employee.department != null)
                    DetailRow(
                      'Jabatan',
                      [request.employee.position, request.employee.department].whereType<String>().join(' · '),
                    ),
                  ..._details(request),
                  if (request.submittedAt != null)
                    DetailRow('Diajukan', '${Fmt.shortDate(request.submittedAt!)} ${Fmt.time(request.submittedAt)}'),
                ],
              ),
            ),
          ),
          if (request.kind == RequestKind.leave && request.deductsSalary && request.status != RequestStatus.cancelled) ...[
            const SizedBox(height: 12),
            const InfoBanner(
              text: 'Jenis izin ini memotong gaji sesuai aturan perusahaan.',
              color: ZColors.warning,
              icon: Icons.payments_outlined,
            ),
          ],
          const SizedBox(height: 12),
          Card(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    switch (request.kind) {
                      RequestKind.overtime => 'Pekerjaan yang dilakukan',
                      RequestKind.loan || RequestKind.expenditure => 'Keperluan',
                      RequestKind.supply => 'Dibutuhkan untuk',
                      _ => 'Alasan',
                    },
                    style: const TextStyle(fontWeight: FontWeight.w600),
                  ),
                  const SizedBox(height: 6),
                  Text(request.reason),
                  if (request.attachmentUrl != null) ...[
                    const SizedBox(height: 12),
                    OutlinedButton.icon(
                      onPressed: () => _showAttachment(request.attachmentUrl!),
                      icon: const Icon(Icons.attach_file_rounded),
                      label: const Text('Lihat lampiran'),
                    ),
                  ],
                ],
              ),
            ),
          ),
          const SizedBox(height: 12),
          Card(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text('Alur persetujuan', style: TextStyle(fontWeight: FontWeight.w600)),
                  const SizedBox(height: 12),
                  ApprovalTimeline(steps: request.steps),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }

  List<Widget> _details(EmployeeRequest request) {
    String date(String key) {
      final value = request.detailDate(key);

      return value == null ? '-' : Fmt.shortDate(value);
    }

    return switch (request.kind) {
      RequestKind.leave => [
          DetailRow('Tanggal', '${date('start_date')} - ${date('end_date')}'),
          DetailRow('Jumlah', '${request.detail('days') ?? '-'} hari'),
        ],
      RequestKind.overtime => [
          DetailRow('Tanggal', date('work_date')),
          DetailRow('Jam', '${request.detail('start_time')} - ${request.detail('end_time')}'),
          DetailRow('Durasi', '${request.detail('hours_label')} jam'),
          DetailRow('Jenis hari', request.detail('day_type_label') ?? '-'),
          DetailRow(
            'Pengali upah',
            ((request.details['multipliers'] as List<dynamic>?) ?? [])
                .map((row) => '${row['hours']} jam x ${row['multiplier']}')
                .join(' + '),
          ),
        ],
      RequestKind.resignation => [
          DetailRow('Hari terakhir', date('last_working_date')),
        ],
      RequestKind.loan => [
          DetailRow('Nominal', Fmt.money(request.details['amount'] as int? ?? 0)),
          DetailRow('Lama cicilan', '${request.detail('tenor_months') ?? '-'} bulan'),
          if (request.status == RequestStatus.approved) ...[
            DetailRow('Sisa kasbon', Fmt.money(request.details['outstanding'] as int? ?? 0)),
            const SizedBox(height: 8),
            const Text('Jadwal potong gaji', style: TextStyle(fontWeight: FontWeight.w600)),
            for (final installment in request.installments)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 4),
                child: Row(
                  children: [
                    Icon(
                      installment.paid ? Icons.check_circle_rounded : Icons.radio_button_unchecked_rounded,
                      size: 18,
                      color: installment.paid ? ZColors.success : ZColors.muted,
                    ),
                    const SizedBox(width: 8),
                    Expanded(child: Text(Fmt.period(installment.period))),
                    Text(Fmt.money(installment.amount)),
                  ],
                ),
              ),
          ],
        ],
      RequestKind.expenditure => [
          DetailRow('Jenis', request.detail('kind_label') ?? '-'),
          DetailRow('Kategori', ((request.details['category'] as Map?)?['name'] as String?) ?? '-'),
          if (request.detail('vendor') != null) DetailRow('Toko / vendor', request.detail('vendor')!),
          const SizedBox(height: 8),
          const Text('Barang / jasa', style: TextStyle(fontWeight: FontWeight.w600)),
          for (final item in request.expenditureItems)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 4),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Expanded(child: Text('${item.name}\n${item.qty} x ${Fmt.money(item.price)}')),
                  Text(Fmt.money(item.subtotal)),
                ],
              ),
            ),
          const Divider(),
          DetailRow('Total', Fmt.money(request.details['amount'] as int? ?? 0)),
          if (request.details['realized'] == true)
            DetailRow('Realisasi', Fmt.money(request.details['actual_amount'] as int? ?? 0)),
          if (request.detail('budget_warning') != null) ...[
            const SizedBox(height: 8),
            InfoBanner(
              text: request.detail('budget_warning')!,
              color: request.detail('budget_warning')!.startsWith('Melebihi') ? ZColors.warning : null,
              icon: Icons.account_balance_outlined,
            ),
          ],
        ],
      RequestKind.supply => [
          DetailRow('Barang', request.detail('item_name') ?? '-'),
          DetailRow('Jumlah', [request.detail('quantity'), request.detail('unit')].whereType<String>().join(' ')),
          if (request.detail('area') != null) DetailRow('Pos', request.detail('area')!),
          if (request.detail('delivery_label') != null) DetailRow('Pengiriman', request.detail('delivery_label')!),
          if (request.details['shipped_at'] != null)
            DetailRow(
              'Dikirim',
              [
                '${Fmt.shortDate(parseServerTime(request.detail('shipped_at')!))} ${Fmt.time(parseServerTime(request.detail('shipped_at')!))}',
                request.detail('shipped_by'),
              ].whereType<String>().join(' · '),
            ),
          if (request.detail('shipping_note') != null) DetailRow('Catatan kirim', request.detail('shipping_note')!),
          if (request.details['received_at'] != null)
            DetailRow(
              'Diterima',
              '${Fmt.shortDate(parseServerTime(request.detail('received_at')!))} ${Fmt.time(parseServerTime(request.detail('received_at')!))}',
            ),
        ],
      RequestKind.attendanceCorrection => [
          DetailRow('Tanggal kerja', date('work_date')),
          DetailRow('Menjadi', request.detail('requested_status_label') ?? '-'),
          if (request.details['shift'] is Map) DetailRow('Shift', (request.details['shift'] as Map)['name'].toString()),
          DetailRow(
            'Jam',
            '${request.detail('requested_check_in') ?? '--:--'} - ${request.detail('requested_check_out') ?? '--:--'}',
          ),
        ],
    };
  }

  Widget _actions(EmployeeRequest request) {
    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
        child: Row(
          children: [
            if (request.canApprove) ...[
              Expanded(
                child: OutlinedButton(
                  style: OutlinedButton.styleFrom(foregroundColor: ZColors.danger, minimumSize: const Size.fromHeight(48)),
                  onPressed: _busy ? null : () => _decide(request, approve: false),
                  child: const Text('Tolak'),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: FilledButton(
                  style: FilledButton.styleFrom(backgroundColor: ZColors.success, minimumSize: const Size.fromHeight(48)),
                  onPressed: _busy ? null : () => _decide(request, approve: true),
                  child: const Text('Setujui'),
                ),
              ),
            ] else ...[
              if (request.canCancel)
                Expanded(
                  child: OutlinedButton(
                    style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(48)),
                    onPressed: _busy ? null : () => _cancel(request),
                    child: const Text('Batalkan'),
                  ),
                ),
              if (request.canCancel && request.canEdit) const SizedBox(width: 12),
              if (request.canEdit)
                Expanded(
                  child: FilledButton(
                    style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(48)),
                    onPressed: _busy ? null : () => _edit(request),
                    child: const Text('Ubah'),
                  ),
                ),
            ],
          ],
        ),
      ),
    );
  }

  /// Tombol tunggal setelah permintaan barang disetujui: kirim (atasan/admin) atau terima (pemohon).
  Widget _deliveryAction({required String label, required IconData icon, required VoidCallback onPressed}) {
    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
        child: FilledButton.icon(
          style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(48)),
          onPressed: _busy ? null : onPressed,
          icon: Icon(icon),
          label: Text(label),
        ),
      ),
    );
  }

  void _showAttachment(String url) {
    showDialog<void>(
      context: context,
      builder: (context) => Dialog(
        clipBehavior: Clip.antiAlias,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            InteractiveViewer(child: AuthImage(url, fit: BoxFit.contain, height: 420)),
            const Padding(
              padding: EdgeInsets.all(12),
              child: Text(
                'Lampiran PDF tidak bisa dipratinjau di sini; buka lewat web admin.',
                style: TextStyle(color: ZColors.muted, fontSize: 12),
              ),
            ),
            TextButton(onPressed: () => Navigator.pop(context), child: const Text('Tutup')),
          ],
        ),
      ),
    );
  }
}

/// Dialog catatan keputusan. Mengembalikan null bila dibatalkan; catatan wajib saat menolak.
Future<String?> showDecisionDialog(BuildContext context, {required bool approve}) {
  return showDialog<String>(context: context, builder: (_) => _DecisionDialog(approve: approve));
}

class _DecisionDialog extends StatefulWidget {
  const _DecisionDialog({required this.approve});

  final bool approve;

  @override
  State<_DecisionDialog> createState() => _DecisionDialogState();
}

class _DecisionDialogState extends State<_DecisionDialog> {
  final _note = TextEditingController();
  String? _error;

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  void _submit() {
    final note = _note.text.trim();
    if (!widget.approve && note.isEmpty) {
      setState(() => _error = 'Alasan penolakan wajib diisi.');
      return;
    }
    Navigator.pop(context, note);
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: Text(widget.approve ? 'Setujui pengajuan' : 'Tolak pengajuan'),
      content: TextField(
        key: const Key('decision-note'),
        controller: _note,
        maxLines: 3,
        maxLength: 1000,
        decoration: InputDecoration(
          labelText: widget.approve ? 'Catatan (opsional)' : 'Alasan penolakan',
          errorText: _error,
        ),
      ),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context), child: const Text('Batal')),
        FilledButton(
          style: FilledButton.styleFrom(
            minimumSize: const Size(88, 44),
            backgroundColor: widget.approve ? ZColors.success : ZColors.danger,
          ),
          onPressed: _submit,
          child: Text(widget.approve ? 'Setujui' : 'Tolak'),
        ),
      ],
    );
  }
}
