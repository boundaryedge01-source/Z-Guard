import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/format.dart';
import '../../core/theme.dart';
import '../../core/widgets/common.dart';
import '../payslips/payslips_repository.dart';
import 'request_models.dart';
import 'request_widgets.dart';
import 'requests_repository.dart';

/// Daftar pengajuan milik pegawai untuk satu jenis, dengan filter status dan tombol ajukan.
class RequestListPage extends ConsumerStatefulWidget {
  const RequestListPage({super.key, required this.kind});

  final RequestKind kind;

  @override
  ConsumerState<RequestListPage> createState() => _RequestListPageState();
}

class _RequestListPageState extends ConsumerState<RequestListPage> {
  RequestStatus? _status;

  (RequestKind, RequestStatus?) get _args => (widget.kind, _status);

  Future<void> _open(String location) async {
    await context.push(location);
    if (mounted) {
      ref.invalidate(myRequestsProvider);
      if (widget.kind == RequestKind.leave) {
        ref.invalidate(leaveBalanceProvider);
      }
      if (widget.kind == RequestKind.loan) {
        ref.invalidate(loanSummaryProvider);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final requests = ref.watch(myRequestsProvider(_args));

    return Scaffold(
      appBar: AppBar(title: Text(widget.kind.label)),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => _open('/requests/${widget.kind.path}/new'),
        icon: const Icon(Icons.add_rounded),
        label: Text(widget.kind.createLabel),
      ),
      body: RefreshIndicator(
        onRefresh: () {
          ref
            ..invalidate(leaveBalanceProvider)
            ..invalidate(loanSummaryProvider);

          return ref.refresh(myRequestsProvider(_args).future);
        },
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 4, 16, 96),
          children: [
            if (widget.kind == RequestKind.leave) ...[
              const LeaveBalanceCard(),
              const SizedBox(height: 12),
            ],
            if (widget.kind == RequestKind.loan) ...[
              const LoanSummaryCard(),
              const SizedBox(height: 12),
            ],
            SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(
                children: [
                  for (final status in <RequestStatus?>[null, ...RequestStatus.values])
                    Padding(
                      padding: const EdgeInsets.only(right: 8),
                      child: ChoiceChip(
                        label: Text(status?.label ?? 'Semua'),
                        selected: _status == status,
                        onSelected: (_) => setState(() => _status = status),
                      ),
                    ),
                ],
              ),
            ),
            const SizedBox(height: 12),
            ...switch (requests) {
              AsyncData(:final value) when value.isEmpty => [
                  const SizedBox(height: 48),
                  Icon(Icons.inbox_outlined, size: 48, color: ZColors.muted.withValues(alpha: 0.6)),
                  const SizedBox(height: 8),
                  Text(
                    _status == null ? 'Belum ada pengajuan.' : 'Tidak ada pengajuan berstatus ${_status!.label.toLowerCase()}.',
                    textAlign: TextAlign.center,
                    style: const TextStyle(color: ZColors.muted),
                  ),
                ],
              AsyncData(:final value) => [
                  for (final request in value)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 8),
                      child: RequestCard(
                        request: request,
                        onTap: () => _open('/requests/${widget.kind.path}/${request.id}'),
                      ),
                    ),
                ],
              AsyncError(:final error) => [
                  const SizedBox(height: 48),
                  ErrorView(error: error, onRetry: () => ref.invalidate(myRequestsProvider(_args))),
                ],
              _ => [const SizedBox(height: 48), const Center(child: CircularProgressIndicator())],
            },
          ],
        ),
      ),
    );
  }
}

/// Ringkasan saldo cuti tahunan tahun berjalan.
class LeaveBalanceCard extends ConsumerWidget {
  const LeaveBalanceCard({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final balance = ref.watch(leaveBalanceProvider).value;
    if (balance == null) {
      return const SizedBox.shrink();
    }

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: balance.notYetEligible
            ? Text(
                'Cuti tahunan bisa diambil mulai ${Fmt.shortDate(balance.eligibleFrom!)} (setelah 12 bulan bekerja).',
                style: const TextStyle(color: ZColors.muted),
              )
            : Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text('Sisa cuti tahunan ${balance.year}', style: const TextStyle(color: ZColors.muted)),
                        const SizedBox(height: 2),
                        Text(
                          '${balance.remaining} hari',
                          style: TextStyle(fontSize: 24, fontWeight: FontWeight.w700, color: ZColors.primary),
                        ),
                      ],
                    ),
                  ),
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.end,
                    children: [
                      Text('Hak ${balance.entitlement + balance.adjustment} hari', style: const TextStyle(fontSize: 12)),
                      Text('Terpakai ${balance.used} hari', style: const TextStyle(fontSize: 12)),
                      if (balance.pending > 0)
                        Text(
                          'Menunggu ${balance.pending} hari',
                          style: const TextStyle(fontSize: 12, color: ZColors.warning),
                        ),
                    ],
                  ),
                ],
              ),
      ),
    );
  }
}

/// Sisa kasbon dan cicilan berikutnya.
class LoanSummaryCard extends ConsumerWidget {
  const LoanSummaryCard({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final summary = ref.watch(loanSummaryProvider).value;
    if (summary == null) {
      return const SizedBox.shrink();
    }

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Sisa kasbon', style: TextStyle(color: ZColors.muted)),
            const SizedBox(height: 2),
            Text(
              Fmt.money(summary.outstanding),
              style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w700),
            ),
            const SizedBox(height: 4),
            Text(
              summary.nextPeriod == null
                  ? 'Tidak ada cicilan berjalan.'
                  : 'Cicilan berikutnya ${Fmt.money(summary.nextAmount ?? 0)} pada gaji ${Fmt.period(summary.nextPeriod!)}.',
              style: const TextStyle(color: ZColors.muted, fontSize: 13),
            ),
          ],
        ),
      ),
    );
  }
}
