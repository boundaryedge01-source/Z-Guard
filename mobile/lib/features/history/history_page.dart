import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/format.dart';
import '../../core/models.dart';
import '../../core/theme.dart';
import '../../core/widgets/common.dart';
import '../attendance/attendance_repository.dart';
import '../home/home_page.dart';

class HistoryRangeNotifier extends Notifier<DateTimeRange> {
  @override
  DateTimeRange build() {
    final today = DateUtils.dateOnly(DateTime.now());

    return DateTimeRange(start: today.subtract(const Duration(days: 29)), end: today);
  }

  void set(DateTimeRange range) => state = range;
}

final historyRangeProvider = NotifierProvider<HistoryRangeNotifier, DateTimeRange>(HistoryRangeNotifier.new);

final historyProvider = FutureProvider.autoDispose<List<Attendance>>((ref) {
  final range = ref.watch(historyRangeProvider);

  return ref.watch(attendanceRepositoryProvider).history(from: range.start, to: range.end);
});

class HistoryPage extends ConsumerWidget {
  const HistoryPage({super.key});

  Future<void> _pickRange(BuildContext context, WidgetRef ref) async {
    final today = DateUtils.dateOnly(DateTime.now());
    final picked = await showDateRangePicker(
      context: context,
      firstDate: DateTime(today.year - 2),
      lastDate: today,
      initialDateRange: ref.read(historyRangeProvider),
      helpText: 'Pilih periode',
      saveText: 'Terapkan',
    );
    if (picked != null) {
      ref.read(historyRangeProvider.notifier).set(picked);
    }
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final range = ref.watch(historyRangeProvider);
    final history = ref.watch(historyProvider);

    return Scaffold(
      appBar: AppBar(title: const Text('Riwayat Absensi')),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
            child: OutlinedButton.icon(
              style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(44), backgroundColor: ZColors.surface),
              onPressed: () => _pickRange(context, ref),
              icon: const Icon(Icons.date_range_rounded),
              label: Text('${Fmt.shortDate(range.start)} - ${Fmt.shortDate(range.end)}'),
            ),
          ),
          Expanded(
            child: RefreshIndicator(
              onRefresh: () => ref.refresh(historyProvider.future),
              child: switch (history) {
                AsyncData(:final value) when value.isEmpty => ListView(
                    children: const [
                      SizedBox(height: 120),
                      Center(child: Text('Tidak ada absensi pada periode ini.', style: TextStyle(color: ZColors.muted))),
                    ],
                  ),
                AsyncData(:final value) => ListView.separated(
                    padding: const EdgeInsets.fromLTRB(16, 0, 16, 24),
                    itemCount: value.length,
                    separatorBuilder: (_, _) => const SizedBox(height: 8),
                    itemBuilder: (context, index) => Card(
                      child: AttendanceTile(
                        attendance: value[index],
                        onTap: () => showAttendanceDetail(context, value[index]),
                      ),
                    ),
                  ),
                AsyncError(:final error) => ListView(
                    children: [
                      const SizedBox(height: 80),
                      ErrorView(error: error, onRetry: () => ref.invalidate(historyProvider)),
                    ],
                  ),
                _ => const Center(child: CircularProgressIndicator()),
              },
            ),
          ),
        ],
      ),
    );
  }
}

Future<void> showAttendanceDetail(BuildContext context, Attendance attendance) {
  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    showDragHandle: true,
    backgroundColor: ZColors.surface,
    builder: (context) => DraggableScrollableSheet(
      expand: false,
      initialChildSize: 0.75,
      maxChildSize: 0.95,
      builder: (context, controller) => ListView(
        controller: controller,
        padding: const EdgeInsets.fromLTRB(20, 0, 20, 24),
        children: [
          Row(
            children: [
              Expanded(
                child: Text(Fmt.dayDate(attendance.workDate), style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
              ),
              StatusChip(attendance.status, label: attendance.statusLabel),
            ],
          ),
          const SizedBox(height: 4),
          Text(
            [attendance.shift?.label, attendance.area?.name].whereType<String>().join(' · '),
            style: const TextStyle(color: ZColors.muted),
          ),
          if (attendance.lateMinutes > 0 || (attendance.earlyLeaveMinutes ?? 0) > 0) ...[
            const SizedBox(height: 12),
            if (attendance.lateMinutes > 0)
              Text('Terlambat ${Fmt.minutes(attendance.lateMinutes)}', style: const TextStyle(color: ZColors.danger)),
            if ((attendance.earlyLeaveMinutes ?? 0) > 0)
              Text('Pulang cepat ${Fmt.minutes(attendance.earlyLeaveMinutes!)}', style: const TextStyle(color: ZColors.warning)),
          ],
          if (attendance.note != null) ...[
            const SizedBox(height: 12),
            Text('Catatan: ${attendance.note}'),
          ],
          const SizedBox(height: 16),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: _CheckColumn(
                  title: 'Masuk',
                  time: attendance.checkInAt,
                  distance: attendance.checkInDistanceM,
                  photoUrl: attendance.checkInPhotoUrl,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: _CheckColumn(
                  title: 'Pulang',
                  time: attendance.checkOutAt,
                  distance: attendance.checkOutDistanceM,
                  photoUrl: attendance.checkOutPhotoUrl,
                ),
              ),
            ],
          ),
          const SizedBox(height: 20),
          OutlinedButton.icon(
            style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(48)),
            onPressed: () {
              Navigator.pop(context);
              context.push('/requests/attendance-corrections/new?date=${Fmt.apiDate(attendance.workDate)}');
            },
            icon: const Icon(Icons.edit_calendar_outlined),
            label: const Text('Ajukan koreksi absensi'),
          ),
        ],
      ),
    ),
  );
}

class _CheckColumn extends StatelessWidget {
  const _CheckColumn({required this.title, this.time, this.distance, this.photoUrl});

  final String title;
  final DateTime? time;
  final int? distance;
  final String? photoUrl;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(title, style: const TextStyle(color: ZColors.muted)),
        Text(Fmt.time(time), style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w700)),
        if (distance != null) Text('${Fmt.distance(distance!)} dari titik', style: const TextStyle(color: ZColors.muted, fontSize: 12)),
        const SizedBox(height: 8),
        AspectRatio(
          aspectRatio: 3 / 4,
          child: ClipRRect(
            borderRadius: BorderRadius.circular(ZRadius.card),
            child: photoUrl == null
                ? Container(
                    color: ZColors.background,
                    alignment: Alignment.center,
                    child: const Text('Tidak ada foto', style: TextStyle(color: ZColors.muted)),
                  )
                : AuthImage(photoUrl!),
          ),
        ),
      ],
    );
  }
}
