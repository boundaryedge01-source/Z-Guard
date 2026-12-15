import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/format.dart';
import '../../core/theme.dart';
import '../../core/widgets/common.dart';
import '../requests/request_widgets.dart';
import 'payslip_models.dart';
import 'payslips_repository.dart';

/// Rincian slip gaji: pendapatan, potongan, iuran perusahaan, dan unduh PDF.
class PayslipDetailPage extends ConsumerStatefulWidget {
  const PayslipDetailPage({super.key, required this.id});

  final int id;

  @override
  ConsumerState<PayslipDetailPage> createState() => _PayslipDetailPageState();
}

class _PayslipDetailPageState extends ConsumerState<PayslipDetailPage> {
  bool _downloading = false;

  Future<void> _download(Payslip payslip) async {
    setState(() => _downloading = true);
    final messenger = ScaffoldMessenger.of(context);
    try {
      final message = await ref.read(payslipsRepositoryProvider).openPdf(payslip);
      if (message != null) {
        messenger.showSnackBar(SnackBar(content: Text(message)));
      }
    } on ApiException catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(error.message)));
    } finally {
      if (mounted) {
        setState(() => _downloading = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final detail = ref.watch(payslipDetailProvider(widget.id));

    return Scaffold(
      appBar: AppBar(title: Text(detail.value?.periodLabel ?? 'Slip Gaji')),
      body: switch (detail) {
        AsyncData(:final value) => _content(value),
        AsyncError(:final error) => ErrorView(error: error, onRetry: () => ref.invalidate(payslipDetailProvider(widget.id))),
        _ => const Center(child: CircularProgressIndicator()),
      },
      bottomNavigationBar: switch (detail) {
        AsyncData(:final value) => SafeArea(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
              child: FilledButton.icon(
                onPressed: _downloading ? null : () => _download(value),
                icon: _downloading
                    ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2.5))
                    : const Icon(Icons.download_rounded),
                label: const Text('Unduh PDF'),
              ),
            ),
          ),
        _ => null,
      },
    );
  }

  Widget _content(Payslip payslip) {
    final company = payslip.linesOf(PayslipLineType.company);

    return RefreshIndicator(
      onRefresh: () => ref.refresh(payslipDetailProvider(widget.id).future),
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
        children: [
          Card(
            color: ZColors.primary,
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text('Gaji diterima', style: TextStyle(color: Colors.white70)),
                  const SizedBox(height: 4),
                  Text(
                    Fmt.money(payslip.net),
                    key: const Key('payslip-net'),
                    style: const TextStyle(color: Colors.white, fontSize: 26, fontWeight: FontWeight.w700),
                  ),
                  if (payslip.startDate != null && payslip.endDate != null) ...[
                    const SizedBox(height: 4),
                    Text(
                      '${Fmt.shortDate(payslip.startDate!)} - ${Fmt.shortDate(payslip.endDate!)}',
                      style: const TextStyle(color: Colors.white70, fontSize: 12),
                    ),
                  ],
                ],
              ),
            ),
          ),
          for (final warning in payslip.warnings) ...[
            const SizedBox(height: 8),
            InfoBanner(text: warning, color: ZColors.warning, icon: Icons.warning_amber_rounded),
          ],
          const SizedBox(height: 12),
          _Section(
            title: 'Pendapatan',
            lines: payslip.linesOf(PayslipLineType.earning),
            totalLabel: 'Total pendapatan',
            total: payslip.gross,
          ),
          const SizedBox(height: 12),
          _Section(
            title: 'Potongan',
            lines: payslip.linesOf(PayslipLineType.deduction),
            totalLabel: 'Total potongan',
            total: payslip.deductions,
          ),
          if (company.isNotEmpty) ...[
            const SizedBox(height: 12),
            _Section(
              title: 'Ditanggung perusahaan',
              subtitle: 'Iuran BPJS yang dibayar perusahaan, tidak memotong gaji Anda.',
              lines: company,
            ),
          ],
        ],
      ),
    );
  }
}

class _Section extends StatelessWidget {
  const _Section({required this.title, required this.lines, this.subtitle, this.totalLabel, this.total});

  final String title;
  final String? subtitle;
  final List<PayslipLine> lines;
  final String? totalLabel;
  final int? total;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(title, style: const TextStyle(fontWeight: FontWeight.w600)),
            if (subtitle != null) ...[
              const SizedBox(height: 2),
              Text(subtitle!, style: const TextStyle(color: ZColors.muted, fontSize: 12)),
            ],
            const SizedBox(height: 8),
            if (lines.isEmpty) const Text('-', style: TextStyle(color: ZColors.muted)),
            for (final line in lines)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 6),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(line.name),
                          if (line.quantityLabel != null && line.quantityLabel!.isNotEmpty)
                            Text(line.quantityLabel!, style: const TextStyle(color: ZColors.muted, fontSize: 12)),
                        ],
                      ),
                    ),
                    const SizedBox(width: 12),
                    Text(Fmt.money(line.amount), style: const TextStyle(fontWeight: FontWeight.w500)),
                  ],
                ),
              ),
            if (totalLabel != null && total != null) ...[
              const Divider(height: 20),
              Row(
                children: [
                  Expanded(child: Text(totalLabel!, style: const TextStyle(fontWeight: FontWeight.w600))),
                  Text(Fmt.money(total!), style: const TextStyle(fontWeight: FontWeight.w700)),
                ],
              ),
            ],
          ],
        ),
      ),
    );
  }
}
