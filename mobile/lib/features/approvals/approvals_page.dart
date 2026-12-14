import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/theme.dart';
import '../../core/widgets/common.dart';
import '../home/home_repository.dart';
import '../requests/request_models.dart';
import '../requests/request_widgets.dart';
import '../requests/requests_repository.dart';

/// Inbox approval: pengajuan anggota tim yang menunggu keputusan, dan riwayat keputusan.
class ApprovalsPage extends ConsumerWidget {
  const ApprovalsPage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    return DefaultTabController(
      length: 2,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Approval'),
          bottom: const TabBar(tabs: [Tab(text: 'Menunggu'), Tab(text: 'Riwayat')]),
        ),
        body: TabBarView(
          children: [
            _ApprovalList(
              provider: approvalInboxProvider,
              emptyText: 'Tidak ada pengajuan yang menunggu keputusan Anda.',
            ),
            _ApprovalList(
              provider: approvalHistoryProvider,
              emptyText: 'Belum ada pengajuan yang Anda proses.',
            ),
          ],
        ),
      ),
    );
  }
}

class _ApprovalList extends ConsumerWidget {
  const _ApprovalList({required this.provider, required this.emptyText});

  final FutureProvider<List<EmployeeRequest>> provider;
  final String emptyText;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final requests = ref.watch(provider);

    Future<void> open(EmployeeRequest request) async {
      await context.push('/approvals/${request.kind.apiValue}/${request.id}');
      ref
        ..invalidate(approvalInboxProvider)
        ..invalidate(approvalHistoryProvider)
        ..invalidate(homeProvider);
    }

    return RefreshIndicator(
      onRefresh: () => ref.refresh(provider.future),
      child: switch (requests) {
        AsyncData(:final value) when value.isEmpty => ListView(
            children: [
              const SizedBox(height: 120),
              Icon(Icons.task_alt_rounded, size: 48, color: ZColors.muted.withValues(alpha: 0.6)),
              const SizedBox(height: 8),
              Text(emptyText, textAlign: TextAlign.center, style: const TextStyle(color: ZColors.muted)),
            ],
          ),
        AsyncData(:final value) => ListView.separated(
            padding: const EdgeInsets.all(16),
            itemCount: value.length,
            separatorBuilder: (_, _) => const SizedBox(height: 8),
            itemBuilder: (_, index) => RequestCard(
              request: value[index],
              showEmployee: true,
              onTap: () => open(value[index]),
            ),
          ),
        AsyncError(:final error) => ListView(
            children: [const SizedBox(height: 120), ErrorView(error: error, onRetry: () => ref.invalidate(provider))],
          ),
        _ => const Center(child: CircularProgressIndicator()),
      },
    );
  }
}
