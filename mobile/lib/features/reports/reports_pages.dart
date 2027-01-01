import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';
import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/format.dart';
import '../../core/theme.dart';
import '../../core/widgets/common.dart';
import '../home/home_repository.dart';
import '../requests/request_models.dart';
import '../requests/request_widgets.dart';
import 'report_models.dart';
import 'report_widgets.dart';
import 'reports_repository.dart';

/// Daftar laporan pos yang terlihat oleh user: miliknya, pos yang sama, dan anak buahnya.
class ReportsPage extends ConsumerStatefulWidget {
  const ReportsPage({super.key});

  @override
  ConsumerState<ReportsPage> createState() => _ReportsPageState();
}

class _ReportsPageState extends ConsumerState<ReportsPage> {
  static const _tabs = <(String, ReportFilter)>[
    ('Belum selesai', (kind: null, openOnly: true)),
    ('Temuan', (kind: ReportKind.finding, openOnly: false)),
    ('Informasi', (kind: ReportKind.info, openOnly: false)),
    ('Semua', (kind: null, openOnly: false)),
  ];

  int _tab = 0;

  ReportFilter get _filter => _tabs[_tab].$2;

  Future<void> _open(String route) async {
    await context.push(route);
    if (mounted) {
      ref
        ..invalidate(reportsProvider)
        ..invalidate(homeProvider);
    }
  }

  @override
  Widget build(BuildContext context) {
    final reports = ref.watch(reportsProvider(_filter));

    return Scaffold(
      appBar: AppBar(title: const Text('Laporan Pos')),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => _open('/reports/new'),
        icon: const Icon(Icons.edit_note_rounded),
        label: const Text('Kirim laporan'),
      ),
      body: RefreshIndicator(
        onRefresh: () => ref.refresh(reportsProvider(_filter).future),
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 4, 16, 96),
          children: [
            SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(
                children: [
                  for (final (index, (label, _)) in _tabs.indexed)
                    Padding(
                      padding: const EdgeInsets.only(right: 8),
                      child: ChoiceChip(
                        label: Text(label),
                        selected: _tab == index,
                        onSelected: (_) => setState(() => _tab = index),
                      ),
                    ),
                ],
              ),
            ),
            const SizedBox(height: 12),
            ...switch (reports) {
              AsyncData(:final value) when value.isEmpty => [
                  const SizedBox(height: 48),
                  Icon(Icons.inbox_outlined, size: 48, color: ZColors.muted.withValues(alpha: 0.6)),
                  const SizedBox(height: 8),
                  Text(
                    _tab == 0
                        ? 'Tidak ada laporan yang menunggu. Kirim laporan bila ada informasi atau kejadian di pos.'
                        : 'Belum ada laporan.',
                    textAlign: TextAlign.center,
                    style: const TextStyle(color: ZColors.muted),
                  ),
                ],
              AsyncData(:final value) => [
                  for (final report in value) ...[
                    ReportCard(report: report, onTap: () => _open('/reports/${report.id}')),
                    const SizedBox(height: 8),
                  ],
                ],
              AsyncError(:final error) => [
                  const SizedBox(height: 48),
                  ErrorView(error: error, onRetry: () => ref.invalidate(reportsProvider(_filter))),
                ],
              _ => [const SizedBox(height: 48), const Center(child: CircularProgressIndicator())],
            },
          ],
        ),
      ),
    );
  }
}

/// Kirim laporan baru: informasi (pilih tujuan) atau temuan (selalu ke atasan).
class ReportFormPage extends ConsumerStatefulWidget {
  const ReportFormPage({super.key});

  @override
  ConsumerState<ReportFormPage> createState() => _ReportFormPageState();
}

class _ReportFormPageState extends ConsumerState<ReportFormPage> {
  final _title = TextEditingController();
  final _body = TextEditingController();
  ReportKind _kind = ReportKind.info;
  ReportAudience _audience = ReportAudience.allPost;
  PickedAttachment? _photo;
  bool _showErrors = false;
  bool _submitting = false;
  Map<String, String> _serverErrors = const {};
  String? _serverMessage;

  @override
  void dispose() {
    _title.dispose();
    _body.dispose();
    super.dispose();
  }

  String? _error(String field) {
    if (_serverErrors[field] case final String message) {
      return message;
    }
    if (!_showErrors) {
      return null;
    }

    return switch (field) {
      'title' when _title.text.trim().isEmpty => 'Judul laporan wajib diisi.',
      'body' when _body.text.trim().isEmpty => 'Isi laporan wajib diisi.',
      _ => null,
    };
  }

  Future<void> _submit() async {
    setState(() {
      _showErrors = true;
      _serverErrors = const {};
      _serverMessage = null;
    });
    if (_error('title') != null || _error('body') != null) {
      return;
    }
    setState(() => _submitting = true);
    try {
      final result = await ref.read(reportsRepositoryProvider).create(
            kind: _kind,
            audience: _kind == ReportKind.finding ? ReportAudience.supervisor : _audience,
            title: _title.text.trim(),
            body: _body.text.trim(),
            photo: _photo,
          );
      ref
        ..invalidate(reportsProvider)
        ..invalidate(homeProvider);
      if (!mounted) {
        return;
      }
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(result.message)));
      context.pushReplacement('/reports/${result.report.id}');
    } on ApiException catch (error) {
      final errors = error.data['errors'];
      setState(() {
        _serverMessage = error.message;
        _serverErrors = errors is Map
            ? {
                for (final entry in errors.entries)
                  entry.key.toString(): entry.value is List ? (entry.value as List).first.toString() : entry.value.toString(),
              }
            : const {};
      });
    } finally {
      if (mounted) {
        setState(() => _submitting = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final isFinding = _kind == ReportKind.finding;

    return Scaffold(
      appBar: AppBar(title: const Text('Kirim laporan')),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
        children: [
          if (_serverMessage != null) ...[
            InfoBanner(text: _serverMessage!, color: ZColors.danger, icon: Icons.error_outline_rounded),
            const SizedBox(height: 12),
          ],
          const Text('Jenis laporan', style: TextStyle(fontWeight: FontWeight.w600)),
          const SizedBox(height: 8),
          SegmentedButton<ReportKind>(
            segments: const [
              ButtonSegment(value: ReportKind.info, label: Text('Informasi'), icon: Icon(Icons.campaign_outlined)),
              ButtonSegment(value: ReportKind.finding, label: Text('Temuan'), icon: Icon(Icons.report_outlined)),
            ],
            selected: {_kind},
            onSelectionChanged: (value) => setState(() => _kind = value.first),
          ),
          const SizedBox(height: 8),
          Text(
            isFinding
                ? 'Kejadian atau kejanggalan yang perlu diperiksa. Dikirim ke atasan, yang akan memberi perintah.'
                : 'Kabar untuk diketahui, mis. paket datang, tamu, lampu mati.',
            style: const TextStyle(color: ZColors.muted, fontSize: 13),
          ),
          const SizedBox(height: 16),
          if (!isFinding) ...[
            const Text('Kirim ke', style: TextStyle(fontWeight: FontWeight.w600)),
            RadioGroup<ReportAudience>(
              groupValue: _audience,
              onChanged: (value) => setState(() => _audience = value ?? _audience),
              child: Column(
                children: [
                  for (final audience in ReportAudience.values)
                    RadioListTile<ReportAudience>(
                      contentPadding: EdgeInsets.zero,
                      value: audience,
                      title: Text(audience.label),
                      subtitle: Text(audience.description),
                    ),
                ],
              ),
            ),
            const SizedBox(height: 8),
          ],
          TextField(
            key: const Key('report_title'),
            controller: _title,
            maxLength: 150,
            textCapitalization: TextCapitalization.sentences,
            onChanged: (_) => setState(() => _serverErrors = const {}),
            decoration: InputDecoration(
              labelText: 'Judul',
              hintText: isFinding ? 'Mis. pintu gudang tidak terkunci' : 'Mis. paket atas nama Pak Hendra',
              errorText: _error('title'),
            ),
          ),
          const SizedBox(height: 4),
          TextField(
            key: const Key('report_body'),
            controller: _body,
            maxLines: 5,
            maxLength: 2000,
            textCapitalization: TextCapitalization.sentences,
            onChanged: (_) => setState(() => _serverErrors = const {}),
            decoration: InputDecoration(
              labelText: 'Isi laporan',
              hintText: 'Apa, di mana, jam berapa',
              alignLabelWithHint: true,
              errorText: _error('body'),
            ),
          ),
          const SizedBox(height: 8),
          const Text('Foto (opsional)', style: TextStyle(fontWeight: FontWeight.w600)),
          const SizedBox(height: 6),
          ReportPhotoField(value: _photo, onChanged: (value) => setState(() => _photo = value)),
          if (_error('photo') != null)
            Padding(
              padding: const EdgeInsets.only(top: 4),
              child: Text(_error('photo')!, style: const TextStyle(color: ZColors.danger, fontSize: 12)),
            ),
          const SizedBox(height: 24),
          FilledButton.icon(
            onPressed: _submitting ? null : _submit,
            icon: _submitting
                ? const SizedBox.square(dimension: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                : const Icon(Icons.send_rounded),
            label: Text(
              _submitting
                  ? 'Mengirim...'
                  : (isFinding || _audience == ReportAudience.supervisor ? 'Kirim ke atasan' : 'Kirim ke semua petugas pos'),
            ),
          ),
        ],
      ),
    );
  }
}

/// Detail laporan: isi, foto, riwayat perintah & tindak lanjut, kolom balas, dan tombol tutup untuk atasan.
class ReportDetailPage extends ConsumerStatefulWidget {
  const ReportDetailPage({super.key, required this.id});

  final int id;

  @override
  ConsumerState<ReportDetailPage> createState() => _ReportDetailPageState();
}

class _ReportDetailPageState extends ConsumerState<ReportDetailPage> {
  final _reply = TextEditingController();
  PickedAttachment? _photo;
  bool _busy = false;

  @override
  void dispose() {
    _reply.dispose();
    super.dispose();
  }

  void _refresh() {
    ref
      ..invalidate(reportDetailProvider(widget.id))
      ..invalidate(reportsProvider)
      ..invalidate(homeProvider);
  }

  Future<void> _send() async {
    final body = _reply.text.trim();
    if (body.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Tulis balasan terlebih dahulu.')));
      return;
    }
    setState(() => _busy = true);
    final messenger = ScaffoldMessenger.of(context);
    try {
      final result = await ref.read(reportsRepositoryProvider).reply(widget.id, body: body, photo: _photo);
      _reply.clear();
      setState(() => _photo = null);
      messenger.showSnackBar(SnackBar(content: Text(result.message)));
      _refresh();
    } on ApiException catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(error.message)));
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }

  Future<void> _close() async {
    final note = TextEditingController();
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Tandai selesai?'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Text('Laporan ditutup dan tidak bisa dibalas lagi. Pelapor diberi tahu.'),
            const SizedBox(height: 12),
            TextField(
              controller: note,
              maxLines: 2,
              decoration: const InputDecoration(labelText: 'Catatan penutup (boleh kosong)'),
            ),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Batal')),
          FilledButton(
            style: FilledButton.styleFrom(minimumSize: const Size(88, 44)),
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Tandai selesai'),
          ),
        ],
      ),
    );
    final text = note.text.trim();
    note.dispose();
    if (confirmed != true || !mounted) {
      return;
    }
    setState(() => _busy = true);
    final messenger = ScaffoldMessenger.of(context);
    try {
      final result = await ref.read(reportsRepositoryProvider).close(widget.id, note: text.isEmpty ? null : text);
      messenger.showSnackBar(SnackBar(content: Text(result.message)));
      _refresh();
    } on ApiException catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(error.message)));
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final detail = ref.watch(reportDetailProvider(widget.id));
    final report = detail.value;

    return Scaffold(
      appBar: AppBar(
        title: Text(report?.kind.label ?? 'Laporan'),
        actions: [
          if (report?.canClose ?? false)
            TextButton(onPressed: _busy ? null : _close, child: const Text('Tandai selesai')),
        ],
      ),
      body: switch (detail) {
        AsyncData(:final value) => RefreshIndicator(
            onRefresh: () => ref.refresh(reportDetailProvider(widget.id).future),
            child: _content(value),
          ),
        AsyncError(:final error) => ErrorView(error: error, onRetry: () => ref.invalidate(reportDetailProvider(widget.id))),
        _ => const Center(child: CircularProgressIndicator()),
      },
      bottomNavigationBar: report != null && report.canReply ? _composer(report) : null,
    );
  }

  Widget _content(PostReport report) {
    final created = report.createdAt;

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
      children: [
        Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    ReportTag(
                      report.kind.label,
                      color: report.isFinding ? ZColors.danger : ZColors.primary,
                      icon: report.isFinding ? Icons.report_outlined : Icons.campaign_outlined,
                    ),
                    const SizedBox(width: 6),
                    ReportTag(report.statusLabel, color: report.status.color),
                  ],
                ),
                const SizedBox(height: 10),
                Text(report.title, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700, color: ZColors.text)),
                const SizedBox(height: 4),
                Text(
                  [
                    report.isMine ? 'Anda' : (report.reporterName ?? '-'),
                    if (report.area != null) report.area!,
                    if (created != null) '${Fmt.dayShort(created)} ${Fmt.time(created)}',
                  ].join(' · '),
                  style: const TextStyle(color: ZColors.muted, fontSize: 13),
                ),
                if (report.fromPatrol && report.patrolCheckpoint != null) ...[
                  const SizedBox(height: 8),
                  InkWell(
                    onTap: report.patrolRoundId == null ? null : () => context.push('/patrol/rounds/${report.patrolRoundId}'),
                    child: Row(
                      children: [
                        Icon(Icons.shield_outlined, size: 16, color: ZColors.primary),
                        const SizedBox(width: 6),
                        Expanded(
                          child: Text(
                            'Dari patroli di ${report.patrolCheckpoint}',
                            style: TextStyle(color: ZColors.primary, fontWeight: FontWeight.w500),
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
                const Divider(height: 24),
                Text(report.body, style: const TextStyle(color: ZColors.text, height: 1.4)),
                if (report.photoUrl case final String url) ...[
                  const SizedBox(height: 12),
                  _Photo(url: url, height: 200),
                ],
                const SizedBox(height: 12),
                Text(
                  report.isFinding ? 'Dikirim ke atasan' : 'Dikirim ke: ${report.audience.label.toLowerCase()}',
                  style: const TextStyle(color: ZColors.muted, fontSize: 12),
                ),
              ],
            ),
          ),
        ),
        const SizedBox(height: 16),
        SectionTitle(report.isFinding ? 'Perintah & tindak lanjut' : 'Tanggapan'),
        if (report.replies.isEmpty)
          Text(
            report.isFinding
                ? (report.canCommand
                    ? 'Belum ada perintah. Tulis perintah di bawah, mis. "Periksa area belakang, foto hasilnya."'
                    : 'Menunggu perintah atasan.')
                : 'Belum ada tanggapan.',
            style: const TextStyle(color: ZColors.muted),
          )
        else
          for (final reply in report.replies) ...[
            _ReplyBubble(reply: reply),
            const SizedBox(height: 8),
          ],
        if (report.isClosed) ...[
          const SizedBox(height: 8),
          InfoBanner(
            text: [
              'Laporan selesai',
              if (report.closedBy != null) 'oleh ${report.closedBy}',
              if (report.closedAt != null) '· ${Fmt.dayShort(report.closedAt!)} ${Fmt.time(report.closedAt)}',
            ].join(' '),
            color: ZColors.success,
            icon: Icons.check_circle_outline,
          ),
        ],
      ],
    );
  }

  Widget _composer(PostReport report) {
    final (label, hint) = report.canCommand
        ? ('Beri perintah', 'Mis. periksa area belakang, foto hasilnya')
        : report.isFinding
            ? ('Laporkan tindak lanjut', 'Mis. sudah diperiksa, pagar belakang aman')
            : ('Tanggapi', 'Tulis tanggapan');

    return SafeArea(
      child: Material(
        color: ZColors.surface,
        elevation: 8,
        child: Padding(
          padding: EdgeInsets.fromLTRB(12, 8, 12, 8 + MediaQuery.viewInsetsOf(context).bottom),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                label,
                style: TextStyle(
                  fontWeight: FontWeight.w600,
                  color: report.canCommand ? ZColors.danger : ZColors.text,
                ),
              ),
              const SizedBox(height: 6),
              if (_photo != null) ...[
                ReportPhotoField(value: _photo, compact: true, onChanged: (value) => setState(() => _photo = value)),
                const SizedBox(height: 6),
              ],
              Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  IconButton(
                    tooltip: 'Lampirkan foto dari kamera',
                    onPressed: _busy
                        ? null
                        : () async {
                            final photo = await ReportPhotoField.pick(context, ImageSource.camera);
                            if (photo != null && mounted) {
                              setState(() => _photo = photo);
                            }
                          },
                    icon: const Icon(Icons.photo_camera_outlined),
                  ),
                  Expanded(
                    child: TextField(
                      key: const Key('report_reply'),
                      controller: _reply,
                      minLines: 1,
                      maxLines: 4,
                      maxLength: 2000,
                      textCapitalization: TextCapitalization.sentences,
                      decoration: InputDecoration(hintText: hint, counterText: '', isDense: true),
                    ),
                  ),
                  const SizedBox(width: 8),
                  IconButton.filled(
                    tooltip: 'Kirim',
                    onPressed: _busy ? null : _send,
                    icon: _busy
                        ? const SizedBox.square(dimension: 18, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                        : const Icon(Icons.send_rounded),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _ReplyBubble extends StatelessWidget {
  const _ReplyBubble({required this.reply});

  final ReportReply reply;

  @override
  Widget build(BuildContext context) {
    final created = reply.createdAt;

    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: ZColors.surface,
        borderRadius: BorderRadius.circular(ZRadius.card),
        border: Border.all(color: reply.isCommand ? reply.color.withValues(alpha: 0.5) : ZColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              ReportTag(reply.kindLabel, color: reply.color),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  reply.isMine ? 'Anda' : (reply.author ?? '-'),
                  style: const TextStyle(fontWeight: FontWeight.w600, color: ZColors.text),
                ),
              ),
              if (created != null)
                Text('${Fmt.dayShort(created)} ${Fmt.time(created)}', style: const TextStyle(color: ZColors.muted, fontSize: 12)),
            ],
          ),
          const SizedBox(height: 6),
          Text(reply.body, style: const TextStyle(color: ZColors.text, height: 1.4)),
          if (reply.photoUrl case final String url) ...[
            const SizedBox(height: 8),
            _Photo(url: url, height: 160),
          ],
        ],
      ),
    );
  }
}

class _Photo extends StatelessWidget {
  const _Photo({required this.url, required this.height});

  final String url;
  final double height;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      button: true,
      label: 'Perbesar foto',
      child: InkWell(
        onTap: () => showDialog<void>(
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
        ),
        child: ClipRRect(
          borderRadius: BorderRadius.circular(ZRadius.control),
          child: AuthImage(url, height: height, width: double.infinity),
        ),
      ),
    );
  }
}
