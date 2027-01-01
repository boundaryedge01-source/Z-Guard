import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/format.dart';
import '../../core/theme.dart';
import '../../core/widgets/common.dart';
import '../home/home_repository.dart';
import '../notifications/alerts.dart';
import 'patrol_models.dart';
import 'patrol_repository.dart';

/// Kartu patroli di beranda: ronde berjalan, titik yang sudah dipindai, tombol pindai.
class PatrolCard extends ConsumerWidget {
  const PatrolCard({super.key});

  Future<void> _open(BuildContext context, WidgetRef ref, String route) async {
    await context.push(route);
    ref
      ..invalidate(patrolTodayProvider)
      ..invalidate(homeProvider);
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final today = ref.watch(patrolTodayProvider);
    // Setiap jadwal terbaru dimuat (buka beranda, absen, pindai), pengingat di HP ikut diperbarui.
    ref.listen(patrolTodayProvider, (_, next) {
      if (next case AsyncData(:final value)) {
        Alerts.instance.syncPatrol(value);
      }
    });

    return Card(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
        child: switch (today) {
          AsyncData(:final value) => _content(context, ref, value),
          AsyncError() => Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text('Jadwal patroli belum termuat. Periksa internet lalu coba lagi.',
                    style: TextStyle(color: ZColors.muted)),
                const SizedBox(height: 4),
                TextButton.icon(
                  onPressed: () => ref.invalidate(patrolTodayProvider),
                  icon: const Icon(Icons.refresh_rounded, size: 18),
                  label: const Text('Coba lagi'),
                ),
              ],
            ),
          _ => const Row(
              children: [
                SizedBox.square(dimension: 18, child: CircularProgressIndicator(strokeWidth: 2)),
                SizedBox(width: 12),
                Expanded(child: Text('Memuat jadwal patroli...', style: TextStyle(color: ZColors.muted))),
              ],
            ),
        },
      ),
    );
  }

  Widget _content(BuildContext context, WidgetRef ref, PatrolToday today) {
    final title = Row(
      children: [
        Icon(Icons.shield_outlined, color: ZColors.primary, size: 20),
        const SizedBox(width: 8),
        const Expanded(
          child: Text('Patroli', style: TextStyle(fontWeight: FontWeight.w600, color: ZColors.text)),
        ),
        if (today.rounds.isNotEmpty)
          TextButton(onPressed: () => _open(context, ref, '/patrol'), child: const Text('Jadwal')),
      ],
    );

    if (today.rounds.isEmpty) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          title,
          const SizedBox(height: 6),
          Text(today.message ?? 'Belum ada jadwal patroli.', style: const TextStyle(color: ZColors.muted)),
        ],
      );
    }

    final current = today.current;
    final next = today.next;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        title,
        const SizedBox(height: 4),
        if (current != null) ...[
          Text(
            'Ronde ${current.roundNo} dari ${current.roundsTotal} · '
            '${Fmt.time(current.windowStart)}–${Fmt.time(current.windowEnd)}',
            style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600, color: ZColors.text, fontFeatures: zTabular),
          ),
          const SizedBox(height: 10),
          PatrolProgress(round: current),
          const SizedBox(height: 14),
          if (current.remaining > 0 && today.isCheckedIn)
            FilledButton.icon(
              onPressed: () => _open(context, ref, '/patrol/scan'),
              icon: const Icon(Icons.qr_code_scanner_rounded),
              label: const Text('Pindai titik patroli'),
            )
          else
            const _Note(icon: Icons.check_circle_outline, color: ZColors.success, text: 'Semua titik ronde ini sudah dipindai.'),
        ] else if (next != null && today.isCheckedIn)
          _Note(
            icon: Icons.schedule_rounded,
            color: ZColors.muted,
            text: 'Ronde ${next.roundNo} dimulai ${Fmt.time(next.windowStart)}. Pengingat akan berbunyi di HP ini.',
          )
        else
          const _Note(icon: Icons.flag_outlined, color: ZColors.muted, text: 'Semua ronde shift ini sudah lewat.'),
        const SizedBox(height: 12),
        RoundStrip(rounds: today.rounds, currentId: today.currentRoundId),
      ],
    );
  }
}

class _Note extends StatelessWidget {
  const _Note({required this.icon, required this.color, required this.text});

  final IconData icon;
  final Color color;
  final String text;

  @override
  Widget build(BuildContext context) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Icon(icon, size: 18, color: color),
        const SizedBox(width: 8),
        Expanded(child: Text(text, style: const TextStyle(color: ZColors.muted))),
      ],
    );
  }
}

/// Bilah kemajuan titik: "2/4 titik" + batang.
class PatrolProgress extends StatelessWidget {
  const PatrolProgress({super.key, required this.round});

  final PatrolRound round;

  @override
  Widget build(BuildContext context) {
    final total = round.checkpointsTotal;
    final value = total == 0 ? 0.0 : round.scansCount / total;

    return Row(
      children: [
        Expanded(
          child: ClipRRect(
            borderRadius: BorderRadius.circular(3),
            child: LinearProgressIndicator(
              value: value,
              minHeight: 6,
              color: round.hasAnomaly ? ZColors.danger : round.status.color,
              backgroundColor: ZColors.border,
            ),
          ),
        ),
        const SizedBox(width: 10),
        Text(
          '${round.scansCount}/$total titik',
          style: const TextStyle(fontWeight: FontWeight.w600, color: ZColors.text, fontFeatures: zTabular),
        ),
      ],
    );
  }
}

/// Deret ronde satu shift: R1 08:00 Selesai, R2 12:00 Berjalan, ...
class RoundStrip extends StatelessWidget {
  const RoundStrip({super.key, required this.rounds, this.currentId});

  final List<PatrolRound> rounds;
  final int? currentId;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        for (final (index, round) in rounds.indexed) ...[
          if (index > 0) const SizedBox(width: 6),
          Expanded(
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 6),
              decoration: BoxDecoration(
                color: round.status.color.withValues(alpha: 0.08),
                borderRadius: BorderRadius.circular(ZRadius.control),
                border: Border.all(
                  color: round.id == currentId ? round.status.color : Colors.transparent,
                  width: 1.5,
                ),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    'R${round.roundNo} · ${Fmt.time(round.windowStart)}',
                    style: const TextStyle(fontSize: 12, color: ZColors.text, fontFeatures: zTabular),
                  ),
                  Text(
                    round.statusLabel,
                    style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: round.status.color),
                  ),
                ],
              ),
            ),
          ),
        ],
      ],
    );
  }
}

/// Label status ronde berwarna.
class PatrolStatusChip extends StatelessWidget {
  const PatrolStatusChip(this.round, {super.key});

  final PatrolRound round;

  @override
  Widget build(BuildContext context) {
    final color = round.status.color;

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(color: color.withValues(alpha: 0.1), borderRadius: BorderRadius.circular(4)),
      child: Text(round.statusLabel, style: TextStyle(color: color, fontSize: 12, fontWeight: FontWeight.w600)),
    );
  }
}

/// Daftar titik satu ronde: sudah (jam, catatan, foto) atau belum.
class CheckpointList extends StatelessWidget {
  const CheckpointList({super.key, required this.round});

  final PatrolRound round;

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        for (final (index, point) in round.points.indexed) ...[
          if (index > 0) const Divider(height: 1),
          _CheckpointTile(point: point),
        ],
      ],
    );
  }
}

class _CheckpointTile extends StatelessWidget {
  const _CheckpointTile({required this.point});

  final PatrolPoint point;

  void _showPhoto(BuildContext context, String url) {
    showDialog<void>(
      context: context,
      builder: (context) => Dialog(
        clipBehavior: Clip.antiAlias,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            InteractiveViewer(child: AuthImage(url, fit: BoxFit.contain, height: 420)),
            TextButton(onPressed: () => Navigator.pop(context), child: const Text('Tutup')),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final scan = point.scan;
    final color = scan == null ? ZColors.muted : (scan.isAnomaly ? ZColors.danger : ZColors.success);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 10),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(
            scan == null
                ? Icons.radio_button_unchecked_rounded
                : (scan.isAnomaly ? Icons.report_rounded : Icons.check_circle_rounded),
            color: color,
            size: 22,
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(point.name, style: const TextStyle(fontWeight: FontWeight.w600, color: ZColors.text)),
                const SizedBox(height: 2),
                Text(
                  scan == null
                      ? 'Belum dipindai'
                      : [
                          Fmt.time(scan.scannedAt),
                          if (scan.isAnomaly) 'Ada kejanggalan',
                          if (scan.distanceM != null) '${Fmt.distance(scan.distanceM!)} dari titik',
                        ].join(' · '),
                  style: TextStyle(color: scan?.isAnomaly ?? false ? ZColors.danger : ZColors.muted, fontSize: 13),
                ),
                if (scan?.note != null) ...[
                  const SizedBox(height: 4),
                  Text(scan!.note!, style: const TextStyle(color: ZColors.text)),
                ],
              ],
            ),
          ),
          if (scan?.photoUrl case final String photoUrl)
            Semantics(
              button: true,
              label: 'Lihat foto ${point.name}',
              child: InkWell(
                onTap: () => _showPhoto(context, photoUrl),
                borderRadius: BorderRadius.circular(ZRadius.control),
                child: ClipRRect(
                  borderRadius: BorderRadius.circular(ZRadius.control),
                  child: AuthImage(photoUrl, width: 52, height: 52),
                ),
              ),
            ),
        ],
      ),
    );
  }
}
