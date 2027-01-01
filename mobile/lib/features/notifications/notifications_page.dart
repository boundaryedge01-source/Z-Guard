import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/format.dart';
import '../../core/theme.dart';
import '../../core/widgets/common.dart';
import '../home/home_repository.dart';
import '../requests/request_models.dart';
import '../requests/requests_repository.dart';

/// Daftar notifikasi pengajuan dan laporan pos; ketuk untuk membuka yang terkait.
class NotificationsPage extends ConsumerWidget {
  const NotificationsPage({super.key});

  Future<void> _markAllRead(WidgetRef ref) async {
    await ref.read(requestsRepositoryProvider).markNotificationsRead();
    ref
      ..invalidate(notificationsProvider)
      ..invalidate(homeProvider);
  }

  Future<void> _open(BuildContext context, WidgetRef ref, AppNotification notification) async {
    if (!notification.isRead) {
      await ref.read(requestsRepositoryProvider).markNotificationsRead(ids: [notification.id]);
      ref
        ..invalidate(notificationsProvider)
        ..invalidate(homeProvider);
    }
    if (notification.kind == 'payslip_released' || notification.kind == 'asset_assigned') {
      if (context.mounted) {
        await context.push(notification.kind == 'asset_assigned' ? '/assets' : '/payslips');
      }
      return;
    }
    if (notification.reportId case final int reportId when context.mounted) {
      await context.push('/reports/$reportId');
      return;
    }
    final kind = notification.requestKind;
    final id = notification.requestId;
    if (kind != null && id != null && context.mounted) {
      await context.push('/approvals/${kind.apiValue}/$id');
    }
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final notifications = ref.watch(notificationsProvider);
    final unread = notifications.value?.unread ?? 0;

    return Scaffold(
      appBar: AppBar(
        title: const Text('Notifikasi'),
        actions: [
          if (unread > 0)
            TextButton(onPressed: () => _markAllRead(ref), child: const Text('Tandai semua dibaca')),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: () => ref.refresh(notificationsProvider.future),
        child: switch (notifications) {
          AsyncData(:final value) when value.items.isEmpty => ListView(
              children: const [
                SizedBox(height: 120),
                Icon(Icons.notifications_none_rounded, size: 48, color: ZColors.muted),
                SizedBox(height: 8),
                Text('Belum ada notifikasi.', textAlign: TextAlign.center, style: TextStyle(color: ZColors.muted)),
              ],
            ),
          AsyncData(:final value) => ListView.separated(
              itemCount: value.items.length,
              separatorBuilder: (_, _) => const Divider(height: 1),
              itemBuilder: (_, index) {
                final item = value.items[index];

                return ListTile(
                  tileColor: item.isRead ? null : ZColors.primaryLight.withValues(alpha: 0.4),
                  leading: CircleAvatar(
                    backgroundColor: ZColors.primaryLight,
                    child: Icon(_icon(item.kind), color: ZColors.primary, size: 20),
                  ),
                  title: Text(
                    item.title,
                    style: TextStyle(fontWeight: item.isRead ? FontWeight.w500 : FontWeight.w700),
                  ),
                  subtitle: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(item.body),
                      const SizedBox(height: 2),
                      Text(
                        '${Fmt.shortDate(item.createdAt)} ${Fmt.time(item.createdAt)}',
                        style: const TextStyle(fontSize: 12, color: ZColors.muted),
                      ),
                    ],
                  ),
                  isThreeLine: true,
                  onTap: () => _open(context, ref, item),
                );
              },
            ),
          AsyncError(:final error) => ListView(
              children: [
                const SizedBox(height: 120),
                ErrorView(error: error, onRetry: () => ref.invalidate(notificationsProvider)),
              ],
            ),
          _ => const Center(child: CircularProgressIndicator()),
        },
      ),
    );
  }

  static IconData _icon(String? kind) => switch (kind) {
        'approval_requested' => Icons.task_alt_rounded,
        'request_decided' => Icons.fact_check_outlined,
        'payslip_released' => Icons.receipt_long_rounded,
        'asset_assigned' => Icons.inventory_2_outlined,
        'supply_to_ship' || 'supply_shipped' => Icons.local_shipping_outlined,
        'report_created' => Icons.campaign_outlined,
        'report_reply' => Icons.forum_outlined,
        'report_closed' => Icons.check_circle_outline,
        _ => Icons.notifications_none_rounded,
      };
}
