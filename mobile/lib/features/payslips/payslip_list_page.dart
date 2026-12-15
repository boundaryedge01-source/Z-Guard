import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/format.dart';
import '../../core/theme.dart';
import '../../core/widgets/common.dart';
import 'payslip_models.dart';
import 'payslips_repository.dart';

/// Daftar slip gaji yang sudah dirilis, terbaru di atas.
class PayslipListPage extends ConsumerWidget {
  const PayslipListPage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final payslips = ref.watch(payslipsProvider);

    return Scaffold(
      appBar: AppBar(title: const Text('Slip Gaji')),
      body: RefreshIndicator(
        onRefresh: () => ref.refresh(payslipsProvider.future),
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
          children: switch (payslips) {
            AsyncData(:final value) when value.isEmpty => [
                const SizedBox(height: 96),
                Icon(Icons.receipt_long_rounded, size: 48, color: ZColors.muted.withValues(alpha: 0.6)),
                const SizedBox(height: 8),
                const Text(
                  'Belum ada slip gaji. Slip muncul di sini setelah gaji bulan itu dirilis.',
                  textAlign: TextAlign.center,
                  style: TextStyle(color: ZColors.muted),
                ),
              ],
            AsyncData(:final value) => [
                for (final payslip in value)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: _PayslipCard(
                      payslip: payslip,
                      onTap: () async {
                        await context.push('/payslips/${payslip.id}');
                        ref.invalidate(payslipsProvider);
                      },
                    ),
                  ),
              ],
            AsyncError(:final error) => [
                const SizedBox(height: 48),
                ErrorView(error: error, onRetry: () => ref.invalidate(payslipsProvider)),
              ],
            _ => [const SizedBox(height: 96), const Center(child: CircularProgressIndicator())],
          },
        ),
      ),
    );
  }
}

class _PayslipCard extends StatelessWidget {
  const _PayslipCard({required this.payslip, required this.onTap});

  final Payslip payslip;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Row(
            children: [
              CircleAvatar(
                backgroundColor: ZColors.primaryLight,
                child: Icon(Icons.receipt_long_rounded, color: ZColors.primary, size: 20),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Flexible(
                          child: Text(payslip.periodLabel, style: const TextStyle(fontWeight: FontWeight.w600)),
                        ),
                        if (payslip.isNew) ...[
                          const SizedBox(width: 8),
                          Container(
                            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                            decoration: BoxDecoration(
                              color: ZColors.success.withValues(alpha: 0.1),
                              borderRadius: BorderRadius.circular(999),
                            ),
                            child: const Text(
                              'Baru',
                              style: TextStyle(color: ZColors.success, fontSize: 12, fontWeight: FontWeight.w600),
                            ),
                          ),
                        ],
                      ],
                    ),
                    const SizedBox(height: 2),
                    Text(
                      'Diterima ${Fmt.money(payslip.net)}',
                      style: const TextStyle(color: ZColors.muted),
                    ),
                  ],
                ),
              ),
              const Icon(Icons.chevron_right_rounded, color: ZColors.muted),
            ],
          ),
        ),
      ),
    );
  }
}
