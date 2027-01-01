import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/format.dart';
import '../../core/theme.dart';
import '../../core/widgets/common.dart';
import '../home/home_repository.dart';
import 'patrol_models.dart';
import 'patrol_repository.dart';
import 'patrol_widgets.dart';

/// Jadwal patroli hari ini milik petugas: semua ronde dan titiknya.
class PatrolTodayPage extends ConsumerWidget {
  const PatrolTodayPage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final today = ref.watch(patrolTodayProvider);
    final canScan = today.value?.isCheckedIn == true && (today.value?.current?.remaining ?? 0) > 0;

    return Scaffold(
      appBar: AppBar(title: const Text('Jadwal Patroli')),
      floatingActionButton: canScan
          ? FloatingActionButton.extended(
              onPressed: () async {
                await context.push('/patrol/scan');
                ref
                  ..invalidate(patrolTodayProvider)
                  ..invalidate(homeProvider);
              },
              icon: const Icon(Icons.qr_code_scanner_rounded),
              label: const Text('Pindai titik'),
            )
          : null,
      body: RefreshIndicator(
        onRefresh: () => ref.refresh(patrolTodayProvider.future),
        child: switch (today) {
          AsyncData(:final value) when value.rounds.isEmpty => ListView(
              children: [
                const SizedBox(height: 120),
                const Icon(Icons.shield_outlined, size: 48, color: ZColors.muted),
                const SizedBox(height: 8),
                Text(
                  value.message ?? 'Belum ada jadwal patroli.',
                  textAlign: TextAlign.center,
                  style: const TextStyle(color: ZColors.muted),
                ),
              ],
            ),
          AsyncData(:final value) => ListView(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 96),
              children: [
                if (value.area != null)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 12),
                    child: Text('Area ${value.area}', style: const TextStyle(color: ZColors.muted)),
                  ),
                for (final round in value.rounds) ...[
                  _RoundCard(round: round, highlighted: round.id == value.currentRoundId),
                  const SizedBox(height: 12),
                ],
              ],
            ),
          AsyncError(:final error) => ListView(
              children: [
                const SizedBox(height: 120),
                ErrorView(error: error, onRetry: () => ref.invalidate(patrolTodayProvider)),
              ],
            ),
          _ => const Center(child: CircularProgressIndicator()),
        },
      ),
    );
  }
}

class _RoundCard extends StatelessWidget {
  const _RoundCard({required this.round, this.highlighted = false, this.showEmployee = false, this.onTap});

  final PatrolRound round;
  final bool highlighted;
  final bool showEmployee;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return Card(
      clipBehavior: Clip.antiAlias,
      shape: highlighted
          ? RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(ZRadius.card),
              side: BorderSide(color: ZColors.primary, width: 1.5),
            )
          : null,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 14, 16, 8),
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
                          showEmployee ? (round.employeeName ?? '-') : 'Ronde ${round.roundNo} dari ${round.roundsTotal}',
                          style: const TextStyle(fontWeight: FontWeight.w600, color: ZColors.text),
                        ),
                        Text(
                          [
                            if (showEmployee) 'Ronde ${round.roundNo}/${round.roundsTotal}',
                            '${Fmt.time(round.windowStart)}–${Fmt.time(round.windowEnd)}',
                            if (showEmployee && round.area != null) round.area!,
                          ].join(' · '),
                          style: const TextStyle(color: ZColors.muted, fontSize: 13, fontFeatures: zTabular),
                        ),
                      ],
                    ),
                  ),
                  if (round.hasAnomaly) ...[
                    const Icon(Icons.report_rounded, color: ZColors.danger, size: 20),
                    const SizedBox(width: 6),
                  ],
                  PatrolStatusChip(round),
                ],
              ),
              const SizedBox(height: 10),
              PatrolProgress(round: round),
              if (!showEmployee) ...[
                const SizedBox(height: 4),
                CheckpointList(round: round),
              ] else
                const SizedBox(height: 8),
            ],
          ),
        ),
      ),
    );
  }
}

/// Detail satu ronde (untuk atasan dari Patroli Tim, atau dari notifikasi).
class PatrolRoundPage extends ConsumerWidget {
  const PatrolRoundPage({super.key, required this.id});

  final int id;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final round = ref.watch(patrolRoundProvider(id));

    return Scaffold(
      appBar: AppBar(title: Text(round.value == null ? 'Ronde patroli' : 'Ronde ${round.value!.roundNo}')),
      body: RefreshIndicator(
        onRefresh: () => ref.refresh(patrolRoundProvider(id).future),
        child: switch (round) {
          AsyncData(:final value) => ListView(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
              children: [
                Card(
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(16, 14, 16, 8),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            Expanded(
                              child: Text(
                                value.employeeName ?? 'Ronde ${value.roundNo}',
                                style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700, color: ZColors.text),
                              ),
                            ),
                            PatrolStatusChip(value),
                          ],
                        ),
                        const SizedBox(height: 2),
                        Text(
                          [
                            'Ronde ${value.roundNo} dari ${value.roundsTotal}',
                            Fmt.dayShort(value.windowStart),
                            '${Fmt.time(value.windowStart)}–${Fmt.time(value.windowEnd)}',
                          ].join(' · '),
                          style: const TextStyle(color: ZColors.muted, fontFeatures: zTabular),
                        ),
                        if (value.area != null || value.shift != null)
                          Text(
                            [value.area, value.shift].whereType<String>().join(' · '),
                            style: const TextStyle(color: ZColors.muted),
                          ),
                        const SizedBox(height: 12),
                        PatrolProgress(round: value),
                        const SizedBox(height: 4),
                        CheckpointList(round: value),
                      ],
                    ),
                  ),
                ),
              ],
            ),
          AsyncError(:final error) => ListView(
              children: [
                const SizedBox(height: 120),
                ErrorView(error: error, onRetry: () => ref.invalidate(patrolRoundProvider(id))),
              ],
            ),
          _ => const Center(child: CircularProgressIndicator()),
        },
      ),
    );
  }
}

/// Untuk atasan/Danru: ronde anak buah dari kemarin sampai 12 jam ke depan.
class TeamPatrolPage extends ConsumerStatefulWidget {
  const TeamPatrolPage({super.key});

  @override
  ConsumerState<TeamPatrolPage> createState() => _TeamPatrolPageState();
}

class _TeamPatrolPageState extends ConsumerState<TeamPatrolPage> {
  /// null = semua; selain itu status yang ditampilkan.
  String _filter = 'perhatian';

  bool _matches(PatrolRound round) => switch (_filter) {
        'perhatian' => round.hasAnomaly || round.status == PatrolStatus.missed || round.status == PatrolStatus.partial,
        'berjalan' => round.status == PatrolStatus.running || round.status == PatrolStatus.waiting,
        _ => true,
      };

  @override
  Widget build(BuildContext context) {
    final team = ref.watch(teamPatrolProvider);

    return Scaffold(
      appBar: AppBar(title: const Text('Patroli Tim')),
      body: RefreshIndicator(
        onRefresh: () => ref.refresh(teamPatrolProvider.future),
        child: switch (team) {
          AsyncData(:final value) => _content(value),
          AsyncError(:final error) => ListView(
              children: [
                const SizedBox(height: 120),
                ErrorView(error: error, onRetry: () => ref.invalidate(teamPatrolProvider)),
              ],
            ),
          _ => const Center(child: CircularProgressIndicator()),
        },
      ),
    );
  }

  Widget _content(TeamPatrol team) {
    final rounds = team.rounds.reversed.where(_matches).toList();
    final attention = team.rounds
        .where((r) => r.hasAnomaly || r.status == PatrolStatus.missed || r.status == PatrolStatus.partial)
        .length;
    final running = team.rounds.where((r) => r.status == PatrolStatus.running).length;
    final done = team.rounds.where((r) => r.status == PatrolStatus.done).length;

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
      children: [
        Text('${team.teamSize} anggota tim · kemarin sampai 12 jam ke depan', style: const TextStyle(color: ZColors.muted)),
        const SizedBox(height: 12),
        Row(
          children: [
            _Stat(label: 'Perlu dicek', value: attention, color: attention > 0 ? ZColors.danger : null),
            _Stat(label: 'Berjalan', value: running),
            _Stat(label: 'Selesai', value: done, color: ZColors.success),
          ],
        ),
        const SizedBox(height: 12),
        Wrap(
          spacing: 8,
          children: [
            for (final (value, label) in const [('perhatian', 'Perlu dicek'), ('berjalan', 'Berjalan & berikutnya'), ('semua', 'Semua')])
              ChoiceChip(
                label: Text(label),
                selected: _filter == value,
                onSelected: (_) => setState(() => _filter = value),
              ),
          ],
        ),
        const SizedBox(height: 12),
        if (rounds.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 48),
            child: Text(
              _filter == 'perhatian'
                  ? 'Tidak ada ronde terlewat atau kejanggalan. Semua aman.'
                  : 'Belum ada ronde patroli tim untuk ditampilkan.',
              textAlign: TextAlign.center,
              style: const TextStyle(color: ZColors.muted),
            ),
          )
        else
          for (final round in rounds) ...[
            _RoundCard(
              round: round,
              showEmployee: true,
              onTap: () => context.push('/patrol/rounds/${round.id}'),
            ),
            const SizedBox(height: 8),
          ],
      ],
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
      child: Card(
        margin: const EdgeInsets.only(right: 8),
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: 12, horizontal: 12),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                '$value',
                style: TextStyle(fontSize: 22, fontWeight: FontWeight.w700, color: color ?? ZColors.text, fontFeatures: zTabular),
              ),
              Text(label, style: const TextStyle(color: ZColors.muted, fontSize: 12)),
            ],
          ),
        ),
      ),
    );
  }
}
