import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/format.dart';
import '../../core/models.dart';
import '../../core/theme.dart';
import '../../core/widgets/common.dart';
import '../attendance/attendance_repository.dart';
import '../auth/auth_controller.dart';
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
          onRefresh: () => ref.refresh(homeProvider.future),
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
                    style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700, color: ZColors.text),
                  ),
                  const SizedBox(height: 2),
                  Text(Fmt.dayDate(data.serverTime), style: const TextStyle(color: ZColors.muted)),
                ],
              ),
            ),
            Avatar(name: profile?.name ?? data.callName, photoUrl: profile?.photoUrl),
          ],
        ),
        const SizedBox(height: 16),
        _TodayCard(data: data, areaName: profile?.area?.name),
        const SizedBox(height: 20),
        const _MenuGrid(),
        const SizedBox(height: 20),
        _SummaryCard(summary: data.summary),
        const SizedBox(height: 20),
        const Text('7 hari terakhir', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
        const SizedBox(height: 8),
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

    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        gradient: const LinearGradient(colors: [ZColors.primary, ZColors.primaryDark]),
        borderRadius: BorderRadius.circular(20),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(Icons.schedule_rounded, color: Colors.white70, size: 18),
              const SizedBox(width: 6),
              Expanded(
                child: Text(
                  current?.shift?.label ?? 'Belum absen masuk',
                  style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w600),
                ),
              ),
              if (current != null) StatusChipOnDark(label: current.statusLabel),
            ],
          ),
          if (areaName != null) ...[
            const SizedBox(height: 4),
            Text(areaName!, style: const TextStyle(color: Colors.white70, fontSize: 13)),
          ],
          const SizedBox(height: 16),
          Row(
            children: [
              Expanded(child: _TimeBox(label: 'Masuk', time: current?.checkInAt)),
              const SizedBox(width: 12),
              Expanded(child: _TimeBox(label: 'Pulang', time: current?.checkOutAt)),
            ],
          ),
          const SizedBox(height: 16),
          if (data.canCheckIn)
            _ActionButton(type: AttendanceType.checkIn)
          else if (data.canCheckOut)
            _ActionButton(type: AttendanceType.checkOut)
          else
            const Center(
              child: Padding(
                padding: EdgeInsets.symmetric(vertical: 8),
                child: Text('Absensi hari ini sudah lengkap. Terima kasih!', style: TextStyle(color: Colors.white)),
              ),
            ),
        ],
      ),
    );
  }
}

class StatusChipOnDark extends StatelessWidget {
  const StatusChipOnDark({super.key, required this.label});

  final String label;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(color: Colors.white24, borderRadius: BorderRadius.circular(999)),
      child: Text(label, style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w600)),
    );
  }
}

class _TimeBox extends StatelessWidget {
  const _TimeBox({required this.label, required this.time});

  final String label;
  final DateTime? time;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(color: Colors.white.withValues(alpha: 0.12), borderRadius: BorderRadius.circular(12)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label, style: const TextStyle(color: Colors.white70, fontSize: 12)),
          const SizedBox(height: 2),
          Text(Fmt.time(time), style: const TextStyle(color: Colors.white, fontSize: 22, fontWeight: FontWeight.w700)),
        ],
      ),
    );
  }
}

class _ActionButton extends StatelessWidget {
  const _ActionButton({required this.type});

  final AttendanceType type;

  @override
  Widget build(BuildContext context) {
    return FilledButton.icon(
      style: FilledButton.styleFrom(backgroundColor: Colors.white, foregroundColor: ZColors.primaryDark),
      onPressed: () => context.push('/attendance/${type.code}'),
      icon: Icon(type == AttendanceType.checkIn ? Icons.login_rounded : Icons.logout_rounded),
      label: Text(type.label),
    );
  }
}

class _MenuGrid extends StatelessWidget {
  const _MenuGrid();

  static const _items = [
    (Icons.history_rounded, 'Riwayat', '/history'),
    (Icons.event_busy_rounded, 'Izin & Cuti', null),
    (Icons.more_time_rounded, 'Lembur', null),
    (Icons.receipt_long_rounded, 'Slip Gaji', null),
    (Icons.account_balance_wallet_outlined, 'Kasbon', null),
    (Icons.task_alt_rounded, 'Approval', null),
  ];

  @override
  Widget build(BuildContext context) {
    return GridView.count(
      crossAxisCount: 3,
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      mainAxisSpacing: 12,
      crossAxisSpacing: 12,
      childAspectRatio: 1.15,
      children: [
        for (final (icon, label, route) in _items)
          Card(
            clipBehavior: Clip.antiAlias,
            child: InkWell(
              onTap: () {
                if (route != null) {
                  context.go(route);
                  return;
                }
                ScaffoldMessenger.of(context)
                  ..hideCurrentSnackBar()
                  ..showSnackBar(SnackBar(content: Text('Menu $label segera hadir.')));
              },
              child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  Icon(icon, color: route != null ? ZColors.primary : ZColors.muted),
                  const SizedBox(height: 6),
                  Text(label, style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w500)),
                  if (route == null)
                    const Text('Segera', style: TextStyle(fontSize: 11, color: ZColors.muted)),
                ],
              ),
            ),
          ),
      ],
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
                _Stat(label: 'Hadir', value: summary.hadir, color: ZColors.success),
                _Stat(label: 'Izin', value: summary.izin, color: ZColors.info),
                _Stat(label: 'Sakit', value: summary.sakit, color: ZColors.warning),
                _Stat(label: 'Terlambat', value: summary.terlambat, color: ZColors.danger),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class _Stat extends StatelessWidget {
  const _Stat({required this.label, required this.value, required this.color});

  final String label;
  final int value;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Column(
        children: [
          Text('$value', style: TextStyle(fontSize: 24, fontWeight: FontWeight.w700, color: color)),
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
