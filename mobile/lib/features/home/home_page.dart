import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/format.dart';
import '../../core/models.dart';
import '../../core/theme.dart';
import '../../core/widgets/common.dart';
import '../attendance/attendance_repository.dart';
import '../auth/auth_controller.dart';
import '../patrol/patrol_repository.dart';
import '../patrol/patrol_widgets.dart';
import 'home_repository.dart';

class HomePage extends ConsumerWidget {
  const HomePage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final home = ref.watch(homeProvider);
    final profile = ref.watch(authControllerProvider).value?.profile;

    return Scaffold(
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: () {
            ref.invalidate(patrolTodayProvider);

            return ref.refresh(homeProvider.future);
          },
          child: switch (home) {
            AsyncData(:final value) => _HomeContent(data: value, profile: profile),
            AsyncError(:final error) => ListView(
                children: [
                  const SizedBox(height: 120),
                  ErrorView(error: error, onRetry: () => ref.invalidate(homeProvider)),
                ],
              ),
            _ => const Center(child: CircularProgressIndicator()),
          },
        ),
      ),
    );
  }
}

class _HomeContent extends StatelessWidget {
  const _HomeContent({required this.data, required this.profile});

  final HomeData data;
  final EmployeeProfile? profile;

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
      children: [
        Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    '${data.greeting}, ${data.callName}',
                    style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w600, color: ZColors.text),
                  ),
                  const SizedBox(height: 2),
                  Text(Fmt.dayDate(data.serverTime), style: const TextStyle(color: ZColors.muted)),
                ],
              ),
            ),
            _NotificationBell(unread: data.unreadNotifications),
            const SizedBox(width: 4),
            Avatar(name: profile?.name ?? data.callName, photoUrl: profile?.photoUrl),
          ],
        ),
        const SizedBox(height: 16),
        _TodayCard(data: data, areaName: profile?.area?.name),
        const SizedBox(height: 12),
        const PatrolCard(),
        const SizedBox(height: 12),
        const _QuickActions(),
        const SizedBox(height: 20),
        _MenuList(data: data),
        const SizedBox(height: 20),
        _SummaryCard(summary: data.summary),
        const SizedBox(height: 20),
        const SectionTitle('7 hari terakhir'),
        if (data.lastWeek.isEmpty)
          const Card(
            child: Padding(
              padding: EdgeInsets.all(16),
              child: Text('Belum ada absensi.', style: TextStyle(color: ZColors.muted)),
            ),
          )
        else
          Card(
            child: Column(
              children: [
                for (final (index, attendance) in data.lastWeek.indexed) ...[
                  if (index > 0) const Divider(height: 1),
                  AttendanceTile(attendance: attendance),
                ],
              ],
            ),
          ),
      ],
    );
  }
}

class _TodayCard extends StatelessWidget {
  const _TodayCard({required this.data, this.areaName});

  final HomeData data;
  final String? areaName;

  @override
  Widget build(BuildContext context) {
    final current = data.currentAttendance;

    return Card(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        current?.shift?.label ?? 'Belum absen masuk',
                        style: const TextStyle(fontWeight: FontWeight.w600, color: ZColors.text),
                      ),
                      if (areaName != null)
                        Padding(
                          padding: const EdgeInsets.only(top: 2),
                          child: Text(areaName!, style: const TextStyle(color: ZColors.muted, fontSize: 13)),
                        ),
                    ],
                  ),
                ),
                if (current != null) StatusChip(current.status, label: current.statusLabel),
              ],
            ),
            const SizedBox(height: 14),
            const Divider(height: 1),
            const SizedBox(height: 14),
            IntrinsicHeight(
              child: Row(
                children: [
                  Expanded(child: _TimeBox(label: 'Masuk', time: current?.checkInAt)),
                  const VerticalDivider(width: 24),
                  Expanded(child: _TimeBox(label: 'Pulang', time: current?.checkOutAt)),
                ],
              ),
            ),
            const SizedBox(height: 16),
            if (data.canCheckIn)
              _ActionButton(type: AttendanceType.checkIn)
            else if (data.canCheckOut)
              _ActionButton(type: AttendanceType.checkOut)
            else
              const Row(
                children: [
                  Icon(Icons.check_circle_outline, size: 18, color: ZColors.success),
                  SizedBox(width: 8),
                  Expanded(
                    child: Text('Absensi hari ini sudah lengkap.', style: TextStyle(color: ZColors.muted)),
                  ),
                ],
              ),
          ],
        ),
      ),
    );
  }
}

class _TimeBox extends StatelessWidget {
  const _TimeBox({required this.label, required this.time});

  final String label;
  final DateTime? time;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: const TextStyle(color: ZColors.muted, fontSize: 13)),
        const SizedBox(height: 2),
        Text(
          Fmt.time(time),
          style: const TextStyle(color: ZColors.text, fontSize: 30, fontWeight: FontWeight.w600, fontFeatures: zTabular),
        ),
      ],
    );
  }
}

class _ActionButton extends StatelessWidget {
  const _ActionButton({required this.type});

  final AttendanceType type;

  @override
  Widget build(BuildContext context) {
    return FilledButton.icon(
      onPressed: () => context.push('/attendance/${type.code}'),
      icon: Icon(type == AttendanceType.checkIn ? Icons.login_rounded : Icons.logout_rounded),
      label: Text(type.label),
    );
  }
}

class _NotificationBell extends ConsumerWidget {
  const _NotificationBell({required this.unread});

  final int unread;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    return IconButton(
      tooltip: 'Notifikasi',
      onPressed: () async {
        await context.push('/notifications');
        ref.invalidate(homeProvider);
      },
      icon: Badge(
        isLabelVisible: unread > 0,
        label: Text(unread > 99 ? '99+' : '$unread'),
        child: const Icon(Icons.notifications_none_rounded),
      ),
    );
  }
}

/// Dua aksi laporan pos yang paling sering: kirim laporan dan minta barang.
class _QuickActions extends ConsumerWidget {
  const _QuickActions();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    Future<void> open(String route) async {
      await context.push(route);
      ref.invalidate(homeProvider);
    }

    return Row(
      children: [
        Expanded(
          child: OutlinedButton.icon(
            style: OutlinedButton.styleFrom(minimumSize: const Size(0, 48)),
            onPressed: () => open('/reports/new'),
            icon: const Icon(Icons.edit_note_rounded),
            label: const Text('Kirim laporan'),
          ),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: OutlinedButton.icon(
            style: OutlinedButton.styleFrom(minimumSize: const Size(0, 48)),
            onPressed: () => open('/requests/supply-requests/new'),
            icon: const Icon(Icons.inventory_2_outlined),
            label: const Text('Minta barang'),
          ),
        ),
      ],
    );
  }
}

class _MenuList extends ConsumerWidget {
  const _MenuList({required this.data});

  final HomeData data;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final payroll = data.hasModule('payroll');
    final items = <(IconData, String, String, String?)>[
      if (data.hasTeam) (Icons.groups_outlined, 'Patroli Tim', '/patrol/team', null),
      if (data.isApprover || data.pendingApprovals > 0)
        (Icons.task_alt_rounded, 'Approval', '/approvals', data.pendingApprovals > 0 ? '${data.pendingApprovals} menunggu' : null),
      (
        Icons.forum_outlined,
        'Laporan Pos',
        '/reports',
        data.openFindings > 0 ? '${data.openFindings} temuan terbuka' : null,
      ),
      (Icons.inventory_2_outlined, 'Permintaan Barang', '/requests/supply-requests', null),
      (Icons.history_rounded, 'Riwayat Absensi', '/history', null),
      (Icons.event_busy_rounded, 'Izin & Cuti', '/requests/leave-requests', null),
      (Icons.more_time_rounded, 'Lembur', '/requests/overtime-requests', null),
      if (payroll) (Icons.receipt_long_rounded, 'Slip Gaji', '/payslips', null),
      if (payroll) (Icons.account_balance_wallet_outlined, 'Kasbon', '/requests/loan-requests', null),
    ];

    Future<void> open(String route) async {
      // Riwayat adalah tab; menu lain dibuka di atas beranda lalu beranda diperbarui saat kembali.
      if (route == '/history') {
        context.go(route);
        return;
      }
      await context.push(route);
      ref.invalidate(homeProvider);
    }

    return Card(
      clipBehavior: Clip.antiAlias,
      child: Column(
        children: [
          for (final (index, (icon, label, route, badge)) in items.indexed) ...[
            if (index > 0) const Divider(height: 1, indent: 56),
            ListTile(
              minTileHeight: 52,
              leading: Icon(icon, color: ZColors.primary),
              title: Text(label, style: const TextStyle(fontWeight: FontWeight.w500, color: ZColors.text)),
              trailing: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  if (badge != null)
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                      decoration: BoxDecoration(
                        color: ZColors.warning.withValues(alpha: 0.1),
                        borderRadius: BorderRadius.circular(4),
                      ),
                      child: Text(
                        badge,
                        style: const TextStyle(color: ZColors.warning, fontSize: 12, fontWeight: FontWeight.w600),
                      ),
                    ),
                  const SizedBox(width: 4),
                  const Icon(Icons.chevron_right, color: ZColors.muted),
                ],
              ),
              onTap: () => open(route),
            ),
          ],
        ],
      ),
    );
  }
}

class _SummaryCard extends ConsumerWidget {
  const _SummaryCard({required this.summary});

  final MonthSummary summary;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final now = DateTime.now();
    final isCurrentMonth = summary.month == now.month && summary.year == now.year;

    void shift(int months) {
      final target = DateTime(summary.year, summary.month + months);
      final isNow = target.month == now.month && target.year == now.year;
      ref.read(summaryMonthProvider.notifier).set(isNow ? null : target);
    }

    return Card(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(8, 8, 8, 16),
        child: Column(
          children: [
            Row(
              children: [
                IconButton(tooltip: 'Bulan sebelumnya', onPressed: () => shift(-1), icon: const Icon(Icons.chevron_left)),
                Expanded(
                  child: Text(
                    'Rekap ${Fmt.monthYear(summary.month, summary.year)}',
                    textAlign: TextAlign.center,
                    style: const TextStyle(fontWeight: FontWeight.w600),
                  ),
                ),
                IconButton(
                  tooltip: 'Bulan berikutnya',
                  onPressed: isCurrentMonth ? null : () => shift(1),
                  icon: const Icon(Icons.chevron_right),
                ),
              ],
            ),
            Row(
              children: [
                _Stat(label: 'Hadir', value: summary.hadir),
                _Stat(label: 'Izin', value: summary.izin),
                _Stat(label: 'Sakit', value: summary.sakit),
                _Stat(label: 'Terlambat', value: summary.terlambat, color: summary.terlambat > 0 ? ZColors.danger : null),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class _Stat extends StatelessWidget {
  const _Stat({required this.label, required this.value, this.color});

  final String label;
  final int value;
  final Color? color;

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Column(
        children: [
          Text(
            '$value',
            style: TextStyle(fontSize: 24, fontWeight: FontWeight.w600, color: color ?? ZColors.text, fontFeatures: zTabular),
          ),
          Text(label, style: const TextStyle(color: ZColors.muted, fontSize: 12)),
        ],
      ),
    );
  }
}

/// Baris absensi untuk beranda & riwayat.
class AttendanceTile extends StatelessWidget {
  const AttendanceTile({super.key, required this.attendance, this.onTap});

  final Attendance attendance;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return ListTile(
      onTap: onTap,
      title: Text(Fmt.dayShort(attendance.workDate), style: const TextStyle(fontWeight: FontWeight.w600)),
      subtitle: Text(
        '${attendance.shift?.name ?? '-'} · ${Fmt.time(attendance.checkInAt)} - ${Fmt.time(attendance.checkOutAt)}',
      ),
      trailing: StatusChip(attendance.status, label: attendance.statusLabel),
    );
  }
}
